<?php

namespace App\Domain\Learning\Actions;

use App\Domain\Catalog\Enums\EnrollmentStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Enrollment;
use App\Domain\Learning\Events\CourseCompleted;
use App\Domain\Learning\Services\CourseOutline;
use App\Models\User;

/** Recalcule l'avancement d'un inscrit, ou de tous après la publication d'une nouvelle version. */
final class RefreshCourseProgress
{
    public function __invoke(Course $course, ?User $only = null): void
    {
        if ($course->currentVersion === null) {
            return;
        }

        $course->enrollments()
            ->whereIn('status', [EnrollmentStatus::Active, EnrollmentStatus::Completed])
            ->when($only, fn ($q) => $q->where('user_id', $only->id))
            ->with('user')
            ->each(fn (Enrollment $enrollment) => $this->refresh($course, $enrollment));
    }

    private function refresh(Course $course, Enrollment $enrollment): void
    {
        $percent = (new CourseOutline($course, $course->currentVersion, $enrollment->user))->percent();
        $justCompleted = $percent === 100 && $enrollment->completed_at === null;

        $enrollment->update([
            'progress_percent' => $percent,
            'status' => $percent === 100 ? EnrollmentStatus::Completed : EnrollmentStatus::Active,
            'completed_at' => $percent === 100 ? ($enrollment->completed_at ?? now()) : null,
        ]);

        if ($justCompleted) {
            CourseCompleted::dispatch($enrollment);
        }
    }
}
