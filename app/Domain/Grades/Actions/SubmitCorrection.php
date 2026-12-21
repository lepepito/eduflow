<?php

namespace App\Domain\Grades\Actions;

use App\Domain\Assessment\Actions\FinalizeAttempt;
use App\Domain\Assessment\Models\AttemptQuestion;
use App\Domain\Grades\Enums\CorrectionRound;
use App\Domain\Grades\Models\Correction;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre la note d'un correcteur sur une réponse ouverte (C7).
 *
 * En double correction, deux correcteurs notent sans voir la note de l'autre. Si leur écart
 * dépasse le seuil de l'évaluation, un troisième regard tranche ; sinon la note est leur moyenne.
 */
final class SubmitCorrection
{
    public function __construct(private readonly FinalizeAttempt $finalize) {}

    /** @param list<float>|null $rubricScores */
    public function __invoke(
        AttemptQuestion $item,
        User $grader,
        float $score,
        ?array $rubricScores = null,
        ?string $comment = null,
    ): Correction {
        $correction = DB::transaction(function () use ($item, $grader, $score, $rubricScores, $comment): Correction {
            $item = AttemptQuestion::whereKey($item->id)->lockForUpdate()->firstOrFail();
            $round = $this->roundFor($item, $grader);

            $correction = Correction::updateOrCreate(
                ['attempt_question_id' => $item->id, 'round' => $round],
                [
                    'grader_id' => $grader->id,
                    'score' => min(max(0, $score), $item->points),
                    'rubric_scores' => $rubricScores,
                    'comment' => $comment,
                ],
            );

            $this->settle($item);

            return $correction;
        });

        ($this->finalize)($item->attempt()->firstOrFail());

        return $correction;
    }

    /** Passage que ce correcteur peut faire, ou null s'il n'a rien à noter sur cette réponse. */
    public function availableRound(AttemptQuestion $item, User $grader): ?CorrectionRound
    {
        $corrections = $item->corrections()->get();
        $own = $corrections->firstWhere('grader_id', $grader->id);

        if ($item->needs_arbitration) {
            // On n'arbitre pas sa propre correction.
            return $own === null ? CorrectionRound::Arbitration : null;
        }

        if ($own !== null) {
            return $own->round;
        }

        if ($corrections->isEmpty()) {
            return CorrectionRound::First;
        }

        $isDouble = $item->attempt->evaluation->double_marking;

        return $isDouble && $corrections->count() === 1 ? CorrectionRound::Second : null;
    }

    private function roundFor(AttemptQuestion $item, User $grader): CorrectionRound
    {
        return $this->availableRound($item, $grader)
            ?? throw new AuthorizationException('Cette réponse est déjà corrigée, ou vous l\'avez déjà notée.');
    }

    private function settle(AttemptQuestion $item): void
    {
        $scores = $item->corrections()->get()->keyBy(fn (Correction $c) => $c->round->value)->map->score;
        $evaluation = $item->attempt->evaluation;

        if ($scores->has('arbitration')) {
            $item->update(['score' => $scores['arbitration'], 'needs_arbitration' => false]);

            return;
        }

        if (! $evaluation->double_marking) {
            $item->update(['score' => $scores['first']]);

            return;
        }

        if ($scores->count() < 2) {
            return;
        }

        $tooFar = abs($scores['first'] - $scores['second']) > (float) $evaluation->marking_gap;

        $item->update([
            'needs_arbitration' => $tooFar,
            'score' => $tooFar ? null : round($scores->avg(), 2),
        ]);
    }
}
