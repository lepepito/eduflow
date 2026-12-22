<?php

namespace App\Console\Commands;

use App\Domain\Assessment\Actions\ReportIncident;
use App\Domain\Assessment\Actions\SaveAnswers;
use App\Domain\Assessment\Actions\StartAttempt;
use App\Domain\Assessment\Actions\SubmitAttempt;
use App\Domain\Assessment\Enums\AttemptStatus;
use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Enums\IncidentType;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\Evaluation;
use App\Models\User;
use Database\Seeders\Demo\AnswerSimulator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Fait composer les candidats fictifs en direct, pour montrer la salle de surveillance sans ouvrir
 * quinze navigateurs. Les réponses passent par les mêmes actions que celles d'un vrai candidat.
 */
#[Signature('demo:live {--minutes=15 : Durée de la simulation} {--speed=1 : Accélère ou ralentit}')]
#[Description('Anime les candidats fictifs de l\'examen ouvert')]
class DemoLive extends Command
{
    private const EVENTS = [IncidentType::TabHidden, IncidentType::WindowBlur, IncidentType::FullscreenExit, IncidentType::Paste, IncidentType::Copy];

    /** Nombre de candidats fictifs visé, toutes salles confondues. */
    private const ROOM_SIZE = 16;

    /** Assez long pour que la case passe « hors ligne » chez le surveillant. */
    private const CUT_SECONDS = 50;

    /** @var array<int, int> candidat hors ligne => instant du retour */
    private array $offline = [];

    public function handle(AnswerSimulator $simulator, SaveAnswers $save, ReportIncident $report, SubmitAttempt $submit, StartAttempt $start): int
    {
        abort_if(app()->isProduction(), 1, 'Commande de démonstration.');

        $end = now()->addMinutes((int) $this->option('minutes'));
        $pause = (int) (1_000_000 / max(0.1, (float) $this->option('speed')));
        $this->seatNewcomers($start);
        $this->info('Candidats fictifs en cours. Ctrl+C pour arrêter.');

        for ($tick = 0; now()->lt($end); $tick++) {
            $attempts = $this->candidates();

            if ($attempts->isEmpty()) {
                $this->warn('Aucun examen ouvert. Remettez les données à zéro : composer run demo');

                return self::FAILURE;
            }

            foreach ($attempts as $attempt) {
                if (($this->offline[$attempt->id] ?? 0) > time()) {
                    continue;
                }

                if (isset($this->offline[$attempt->id])) {
                    unset($this->offline[$attempt->id]);
                    $report($attempt, IncidentType::Offline, ['duration_s' => self::CUT_SECONDS]);
                    $this->line("{$attempt->user->name} est de nouveau en ligne");
                }

                // Le signe de vie part toutes les dix secondes, décalé d'un candidat à l'autre.
                if (($tick + $attempt->id) % 10 === 0) {
                    $save($attempt->id, []);
                }

                match (true) {
                    mt_rand(1, 14) === 1 => $this->answerNext($attempt, $simulator, $save),
                    mt_rand(1, 160) === 1 => $report($attempt, self::EVENTS[array_rand(self::EVENTS)]),
                    mt_rand(1, 400) === 1 => $this->offline[$attempt->id] = time() + self::CUT_SECONDS,
                    default => null,
                };

                if ($tick > 60 && mt_rand(1, 500) === 1) {
                    $submit($attempt);
                    $this->line("{$attempt->user->name} a remis sa copie");
                }
            }

            usleep($pause);
        }

        return self::SUCCESS;
    }

    /**
     * La démonstration peut commencer longtemps après la remise à zéro, quand les premiers candidats
     * ont épuisé leur temps : d'autres inscrits entrent alors en salle.
     */
    private function seatNewcomers(StartAttempt $start): void
    {
        $missing = self::ROOM_SIZE - $this->candidates()->count();
        $exam = Evaluation::where('kind', EvaluationKind::Exam)->where('opens_at', '<=', now())->where('closes_at', '>', now()->addMinutes(20))->has('rooms')->first();

        if ($missing <= 0 || $exam === null) {
            return;
        }

        // Condition d'accès levée en mémoire seulement : les vrais apprenants y restent soumis.
        $exam->access_rule = null;

        $this->fictional(User::query())
            ->whereHas('enrollments', fn ($q) => $q->active()->where('course_id', $exam->course_id))
            ->whereNotIn('id', $exam->attempts()->select('user_id'))
            ->limit($missing)
            ->get()
            ->each(fn (User $user) => $start($exam, $user));
    }

    /**
     * Les comptes inventés, sauf celui que l'on utilise soi-même pendant la démonstration.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $users
     * @return Builder<TModel>
     */
    private function fictional(Builder $users): Builder
    {
        return $users->where('email', '!=', 'apprenant@eduflow.test')->where('email', 'like', '%@eduflow.test');
    }

    /**
     * Les copies ouvertes des candidats fictifs.
     *
     * @return Collection<int, Attempt>
     */
    private function candidates(): Collection
    {
        return Attempt::where('status', AttemptStatus::InProgress)
            ->whereNotNull('room_id')
            ->whereHas('user', $this->fictional(...))
            ->with('user', 'evaluation')
            ->get();
    }

    private function answerNext(Attempt $attempt, AnswerSimulator $simulator, SaveAnswers $save): void
    {
        $item = $attempt->questions()->with('question')
            ->whereNotIn('question_id', $attempt->answers()->pluck('question_id'))
            ->first();

        if ($item !== null) {
            $save($attempt->id, [[
                'question_id' => $item->question_id,
                'value' => $simulator->value($item->question, $simulator->ability($attempt->user)),
                'seq' => 1,
            ]]);
        }
    }
}
