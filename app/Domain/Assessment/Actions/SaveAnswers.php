<?php

namespace App\Domain\Assessment\Actions;

use App\Domain\Assessment\Enums\IncidentType;
use App\Domain\Assessment\Events\ProctorFeed;
use App\Domain\Assessment\Exceptions\AttemptRefused;
use App\Domain\Assessment\Models\AnswerEvent;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Services\AnswerStore;
use App\Domain\Assessment\Services\SavedAnswers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre un lot de réponses. Un lot vide est un simple battement de cœur.
 *
 * Le serveur ne confirme qu'une fois la réponse écrite en base. S'il redémarre avant,
 * le navigateur n'a pas sa confirmation, il renvoie, et l'écriture idempotente absorbe le doublon.
 */
final class SaveAnswers
{
    public function __construct(
        private readonly AnswerStore $store,
        private readonly ReportIncident $reportIncident,
    ) {}

    /**
     * @param  list<array{question_id: int, value: mixed, seq: int, client_at?: string|null}>  $answers
     * @param  bool  $offline  Le lot vient de la file locale, envoyée après une coupure.
     */
    public function __invoke(int $attemptId, array $answers, bool $offline = false): SavedAnswers
    {
        $now = CarbonImmutable::now();

        [$attempt, $answers, $isLate, $wasAway] = DB::transaction(function () use ($attemptId, $answers, $offline, $now): array {
            // Verrou : une remise simultanée passe avant ou après cette écriture, jamais au milieu.
            // La copie est lue ici et nulle part ailleurs, avec le temps que le surveillant a pu ajouter.
            $attempt = Attempt::withoutGlobalScopes()->lockForUpdate()->findOrFail($attemptId);

            if (! $attempt->isOpen()) {
                throw AttemptRefused::closed();
            }

            $isLate = $attempt->deadline_at !== null
                && $now->greaterThan($attempt->deadline_at->addSeconds(Attempt::GRACE_SECONDS));

            if ($isLate) {
                $answers = $this->answersWrittenInTime($attempt, $answers, $offline, $now);
            }

            $answers = $this->onlyDrawnQuestions($attempt, $answers);
            $wasAway = $attempt->last_seen_at === null
                || $attempt->last_seen_at->lt($now->subSeconds(Attempt::offlineAfterSeconds()));

            $this->store->save($attempt, $answers, $now);
            $this->journal($attempt, $answers, $offline ? 'offline_sync' : 'online', $now);

            // Mise à jour directe : pas d'événement de modèle à déclencher sur ce chemin très fréquenté.
            Attempt::withoutGlobalScopes()->whereKey($attemptId)->update(['last_seen_at' => $now]);

            return [$attempt, $answers, $isLate, $wasAway];
        }, attempts: 3);

        if ($isLate && $answers !== []) {
            ($this->reportIncident)($attempt, IncidentType::LateSync, ['answers' => count($answers)]);
        }

        $this->tellProctor($attempt, hasNews: $answers !== [], isBack: $wasAway, at: $now);

        return new SavedAnswers($attempt, array_map(fn (array $a) => ['question_id' => $a['question_id'], 'seq' => $a['seq']], $answers));
    }

    /**
     * À 8 000 candidats, tout diffuser ferait mille messages par seconde. Un signe de vie ne l'est donc pas, et
     * les réponses d'un même candidat le sont au plus toutes les cinq secondes. La page du surveillant relit de
     * toute façon la salle au rythme des signes de vie.
     */
    private function tellProctor(Attempt $attempt, bool $hasNews, bool $isBack, CarbonImmutable $at): void
    {
        if ($isBack || ($hasNews && Cache::add("exam:progress:{$attempt->id}", true, 5))) {
            ProctorFeed::progress($attempt, $at);
        }
    }

    /**
     * Après l'échéance, seule une file hors ligne est encore lue, pendant deux minutes, et seulement
     * pour les réponses saisies avant l'échéance. L'heure du navigateur étant falsifiable, le jury est prévenu.
     *
     * @param  list<array<string, mixed>>  $answers
     * @return list<array<string, mixed>>
     */
    private function answersWrittenInTime(Attempt $attempt, array $answers, bool $offline, CarbonImmutable $now): array
    {
        if (! $offline || $now->greaterThan($attempt->deadline_at->addSeconds(Attempt::OFFLINE_GRACE_SECONDS))) {
            throw AttemptRefused::tooLate();
        }

        return array_values(array_filter(
            $answers,
            fn (array $a) => isset($a['client_at'])
                && CarbonImmutable::parse($a['client_at'])->lessThanOrEqualTo($attempt->deadline_at),
        ));
    }

    /**
     * @param  list<array<string, mixed>>  $answers
     * @return list<array<string, mixed>>
     */
    private function onlyDrawnQuestions(Attempt $attempt, array $answers): array
    {
        if ($answers === []) {
            return [];
        }

        $drawn = $attempt->questions()
            ->whereIn('question_id', array_column($answers, 'question_id'))
            ->pluck('question_id')
            ->flip();

        return array_values(array_filter($answers, fn (array $a) => $drawn->has($a['question_id'])));
    }

    /** @param list<array<string, mixed>> $answers */
    private function journal(Attempt $attempt, array $answers, string $source, CarbonImmutable $now): void
    {
        AnswerEvent::insert(array_map(fn (array $a) => [
            'attempt_id' => $attempt->id,
            'question_id' => $a['question_id'],
            'seq' => $a['seq'],
            'value_hash' => hash('sha256', (string) json_encode($a['value'])),
            'source' => $source,
            'received_at' => $now->format('Y-m-d H:i:s.v'),
        ], $answers));
    }
}
