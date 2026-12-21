<?php

namespace App\Domain\Grades\Actions;

use App\Domain\Catalog\Models\Course;
use App\Domain\Grades\Enums\GradeStatus;
use App\Domain\Grades\Models\Grade;
use App\Domain\Identity\Models\ActivityLog;
use App\Models\User;

/** Le jury valide les notes proposées d'une évaluation, ou les notes finales du cours (C9). */
final class ValidateGrades
{
    public function __invoke(Course $course, ?int $evaluationId, User $by): int
    {
        $grades = Grade::where('course_id', $course->id)
            ->where('evaluation_id', $evaluationId)
            ->where('status', GradeStatus::Draft)
            ->get();

        $grades->each->update([
            'status' => GradeStatus::Validated,
            'validated_by' => $by->id,
            'validated_at' => now(),
        ]);

        if ($grades->isNotEmpty()) {
            ActivityLog::record('grades.validated', $course, [
                'evaluation_id' => $evaluationId,
                'count' => $grades->count(),
            ], $by);
        }

        return $grades->count();
    }
}
