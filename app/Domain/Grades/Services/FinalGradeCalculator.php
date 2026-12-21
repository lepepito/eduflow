<?php

namespace App\Domain\Grades\Services;

use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Catalog\Models\Course;
use App\Domain\Grades\Models\Grade;
use App\Domain\Grades\Models\GradingComponent;
use App\Models\User;

/** Note finale d'un cours : moyenne pondérée de ses composantes, selon la formule du cours (§6). */
final class FinalGradeCalculator
{
    /** Note sur 20, ou null tant qu'il manque une composante. */
    public function compute(Course $course, User $user): ?float
    {
        $components = $course->gradingComponents()->with('evaluation')->get();
        $weight = $components->sum('weight');

        if ($components->isEmpty() || $weight <= 0) {
            return null;
        }

        $sum = 0.0;

        foreach ($components as $component) {
            $value = $this->value($component, $course, $user);

            if ($value === null) {
                return null;
            }

            $sum += $value * $component->weight;
        }

        return round($sum / $weight, 2);
    }

    private function value(GradingComponent $component, Course $course, User $user): ?float
    {
        if ($component->kind === 'participation') {
            $percent = $course->enrollments()->where('user_id', $user->id)->value('progress_percent');

            return $percent === null ? null : $percent / 100 * 20;
        }

        $evaluation = $component->evaluation;

        return $evaluation === null ? null : $this->scoreOf($evaluation, $user);
    }

    private function scoreOf(Evaluation $evaluation, User $user): ?float
    {
        if ($evaluation->kind === EvaluationKind::Quiz) {
            $best = $evaluation->attempts()->where('user_id', $user->id)->max('score');

            return $best === null ? null : (float) $best;
        }

        $grade = Grade::published()
            ->where('evaluation_id', $evaluation->id)
            ->where('user_id', $user->id)
            ->first();

        if ($grade !== null) {
            return $grade->value;
        }

        // Absent à une épreuve terminée : zéro.
        $wasAbsent = $evaluation->window() === 'closed'
            && $evaluation->attempts()->where('user_id', $user->id)->doesntExist();

        return $wasAbsent ? 0.0 : null;
    }
}
