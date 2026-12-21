<?php

namespace App\Console\Commands;

use App\Domain\Assessment\Actions\ReportIncident;
use App\Domain\Assessment\Actions\SaveAnswers;
use App\Domain\Assessment\Actions\SubmitAttempt;
use App\Domain\Assessment\Enums\AttemptStatus;
use App\Domain\Assessment\Enums\IncidentType;
use App\Domain\Assessment\Models\Attempt;
use Database\Seeders\Demo\AnswerSimulator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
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

    /** @var array<int, int> candidat hors ligne => instant du retour */
    private array $offline = [];

    public function handle(AnswerSimulator $simulator, SaveAnswers $save, ReportIncident $report, SubmitAttempt $submit): int
    {
        abort_if(app()->isProduction(), 1, 'Commande de démonstration.');

        $end = now()->addMinutes((int) $this->option('minutes'));
        $pause = (int) (1_000_000 / max(0.1, (float) $this->option('speed')));
        $this->info('Candidats fictifs en cours. Ctrl+C pour arrêter.');

        for ($tick = 0; now()->lt($end); $tick++) {
            $attempts = $this->candidates();

            if ($attempts->isEmpty()) {
                $this->warn('Aucun candidat fictif en cours d\'épreuve. Lancez d\'abord : composer run demo');

                return self::FAILURE;
            }

            foreach ($attempts as $attempt) {
                if (($this->offline[$attempt->id] ?? 0) > time()) {
                    continue;
                }

                if (isset($this->offline[$attempt->id])) {
                    unset($this->offline[$attempt->id]);
                    $report($attempt, IncidentType::Offline, ['duration_s' => 25]);
                    $this->line("{$attempt->user->name} est de nouveau en ligne");
                }

                // Le signe de vie part toutes les dix secondes, décalé d'un candidat à l'autre.
                if (($tick + $attempt->id) % 10 === 0) {
                    $save($attempt, []);
                }

                match (true) {
                    mt_rand(1, 14) === 1 => $this->answerNext($attempt, $simulator, $save),
                    mt_rand(1, 160) === 1 => $report($attempt, self::EVENTS[array_rand(self::EVENTS)]),
                    mt_rand(1, 400) === 1 => $this->offline[$attempt->id] = time() + 25,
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

    /** Les copies ouvertes, sauf celles des comptes que l'on utilise soi-même pendant la démonstration. @return Collection<int, Attempt> */
    private function candidates(): Collection
    {
        return Attempt::where('status', AttemptStatus::InProgress)
            ->whereNotNull('room_id')
            ->whereHas('user', fn ($q) => $q->where('email', '!=', 'apprenant@eduflow.test')->where('email', 'like', '%@eduflow.test'))
            ->with('user', 'evaluation')
            ->get();
    }

    private function answerNext(Attempt $attempt, AnswerSimulator $simulator, SaveAnswers $save): void
    {
        $item = $attempt->questions()->with('question')
            ->whereNotIn('question_id', $attempt->answers()->pluck('question_id'))
            ->first();

        if ($item !== null) {
            $save($attempt, [[
                'question_id' => $item->question_id,
                'value' => $simulator->value($item->question, $simulator->ability($attempt->user_id)),
                'seq' => 1,
            ]]);
        }
    }
}
