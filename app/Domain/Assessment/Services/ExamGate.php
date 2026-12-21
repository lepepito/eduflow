<?php

namespace App\Domain\Assessment\Services;

use App\Domain\Assessment\Enums\EvaluationStatus;
use App\Domain\Assessment\Exceptions\AttemptRefused;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Learning\Rules\RuleParser;
use App\Domain\Learning\Services\DatabaseLearnerFacts;
use App\Models\User;

/**
 * Décide si un candidat peut commencer une évaluation (§6) : inscrit au cours, dans la
 * fenêtre de temps, prérequis satisfaits, et tentatives restantes.
 */
final class ExamGate
{
    /** Motif du refus, ou null si le candidat peut commencer. */
    public function refusal(Evaluation $evaluation, User $user): ?AttemptRefused
    {
        if ($evaluation->status !== EvaluationStatus::Ready) {
            return AttemptRefused::notAllowed('draft', 'Cette évaluation n\'est pas encore ouverte.');
        }

        if (! $user->isEnrolledIn($evaluation->course)) {
            return AttemptRefused::notAllowed('not_enrolled', 'Vous n\'êtes pas inscrit au cours de cette évaluation.');
        }

        if ($evaluation->window() === 'upcoming') {
            return AttemptRefused::notAllowed('upcoming', 'L\'épreuve n\'est pas encore ouverte.');
        }

        if ($evaluation->window() === 'closed') {
            return AttemptRefused::notAllowed('closed', 'L\'épreuve est terminée.');
        }

        if (! RuleParser::parse($evaluation->access_rule)->isSatisfiedBy(new DatabaseLearnerFacts($user))) {
            return AttemptRefused::notAllowed('prerequisites', 'Il vous reste des prérequis à valider avant cette épreuve.');
        }

        if ($this->attemptsLeft($evaluation, $user) === 0) {
            return AttemptRefused::notAllowed('no_attempt_left', 'Vous avez déjà passé cette évaluation.');
        }

        return null;
    }

    /** Une tentative d'examen est unique, quelle que soit la configuration. null = illimité. */
    public function attemptsLeft(Evaluation $evaluation, User $user): ?int
    {
        $max = $evaluation->isExam() ? 1 : $evaluation->max_attempts;

        return $max === null ? null : max(0, $max - $evaluation->attempts()->where('user_id', $user->id)->count());
    }
}
