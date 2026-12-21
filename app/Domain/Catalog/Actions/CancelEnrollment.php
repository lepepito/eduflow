<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\EnrollmentStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Enrollment;
use App\Domain\Identity\Models\ActivityLog;
use App\Domain\Identity\Notifications\AppNotice;
use Illuminate\Support\Facades\DB;

/** Annule une inscription et donne la place libérée au premier de la liste d'attente. */
final class CancelEnrollment
{
    public function __invoke(Enrollment $enrollment): void
    {
        $promoted = DB::transaction(function () use ($enrollment): ?Enrollment {
            $course = Course::whereKey($enrollment->course_id)->lockForUpdate()->firstOrFail();

            $enrollment->update(['status' => EnrollmentStatus::Cancelled, 'waitlist_position' => null]);
            ActivityLog::record('enrollment.cancelled', $course, ['learner' => $enrollment->user->name]);

            return $this->promoteNext($course);
        });

        $promoted?->user->notify(new AppNotice(
            title: 'Une place s\'est libérée',
            body: 'Vous êtes maintenant inscrit au cours « :course ».',
            url: route('learn.courses.show', $promoted->course),
            icon: 'course',
            params: ['course' => $promoted->course->title],
        ));
    }

    private function promoteNext(Course $course): ?Enrollment
    {
        if ($course->seatsLeft() === 0) {
            return null;
        }

        $next = $course->enrollments()
            ->where('status', EnrollmentStatus::Waitlisted)
            ->orderBy('waitlist_position')
            ->first();

        $next?->update(['status' => EnrollmentStatus::Active, 'waitlist_position' => null]);

        return $next;
    }
}
