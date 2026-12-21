<?php

namespace App\Domain\Assessment\Actions;

use App\Domain\Assessment\Enums\AttemptStatus;
use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Events\AttemptGraded;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Grades\Enums\GradeStatus;
use App\Domain\Grades\Models\Grade;

/** Calcule la note sur 20 d'une copie quand toutes ses questions sont notées. */
final class FinalizeAttempt
{
    public function __invoke(Attempt $attempt): void
    {
        $questions = $attempt->questions()->get();

        if ($questions->contains(fn ($q) => $q->score === null || $q->needs_arbitration)) {
            return;
        }

        $total = $questions->sum('points');

        $attempt->update([
            'score' => $total > 0 ? round($questions->sum('score') / $total * 20, 2) : 0,
            'status' => AttemptStatus::Graded,
            'graded_at' => now(),
        ]);

        // Un quiz est formatif : son score suffit. Examens et devoirs donnent une note à valider par le jury.
        if ($attempt->evaluation->kind !== EvaluationKind::Quiz) {
            $this->proposeGrade($attempt);
        }

        AttemptGraded::dispatch($attempt);
    }

    private function proposeGrade(Attempt $attempt): void
    {
        $grade = Grade::firstOrNew([
            'user_id' => $attempt->user_id,
            'course_id' => $attempt->evaluation->course_id,
            'evaluation_id' => $attempt->evaluation_id,
        ]);

        // Une note déjà publiée ne bouge plus ; elle se rectifie.
        if ($grade->exists && $grade->isPublished()) {
            return;
        }

        $grade->fill([
            'attempt_id' => $attempt->id,
            'value' => $attempt->score,
            'status' => GradeStatus::Draft,
        ])->save();
    }
}
