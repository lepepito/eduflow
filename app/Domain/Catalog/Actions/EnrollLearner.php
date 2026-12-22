<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\EnrollmentSource;
use App\Domain\Catalog\Enums\EnrollmentStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Enrollment;
use App\Domain\Catalog\Models\Group;
use App\Domain\Identity\Models\ActivityLog;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Inscrit un apprenant ; si le quota est atteint, il rejoint la liste d'attente (A3). */
final class EnrollLearner
{
    public function __invoke(
        User $user,
        Course $course,
        EnrollmentSource $source = EnrollmentSource::Individual,
        ?Group $group = null,
        ?CarbonInterface $endsAt = null,
    ): Enrollment {
        return DB::transaction(function () use ($user, $course, $source, $group, $endsAt): Enrollment {
            // Verrou sur le cours : deux inscriptions simultanées ne prennent pas la même dernière place.
            $course = Course::whereKey($course->id)->lockForUpdate()->firstOrFail();
            $existing = Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->first();

            if ($existing !== null && $this->alreadyHasAccess($existing)) {
                $existing->update(array_filter([
                    'group_id' => $existing->group_id ?? $group?->id,
                    // Un achat ou un renouvellement prolonge l'accès.
                    'ends_at' => $existing->ends_at !== null ? $endsAt : null,
                ]));

                return $existing;
            }

            $isFull = $course->seatsLeft() === 0;

            $enrollment = Enrollment::updateOrCreate(
                ['user_id' => $user->id, 'course_id' => $course->id],
                [
                    'group_id' => $group?->id ?? $existing?->group_id ?? $this->smallestGroup($course)->id,
                    'source' => $source,
                    'status' => $isFull ? EnrollmentStatus::Waitlisted : EnrollmentStatus::Active,
                    'waitlist_position' => $isFull ? $this->nextWaitlistPosition($course) : null,
                    'ends_at' => $endsAt,
                ],
            );

            ActivityLog::record('enrollment.created', $course, [
                'learner' => $user->name,
                'source' => $source->value,
                'status' => $enrollment->status->value,
            ]);

            return $enrollment;
        });
    }

    private function alreadyHasAccess(Enrollment $enrollment): bool
    {
        return in_array($enrollment->status, [EnrollmentStatus::Active, EnrollmentStatus::Completed], true)
            && ($enrollment->ends_at === null || $enrollment->ends_at->isFuture());
    }

    private function nextWaitlistPosition(Course $course): int
    {
        return (int) $course->enrollments()->where('status', EnrollmentStatus::Waitlisted)->max('waitlist_position') + 1;
    }

    /** Un formateur ne voit que ses groupes : un inscrit sans groupe ne serait suivi par personne. */
    private function smallestGroup(Course $course): Group
    {
        return $course->groups()->withCount('enrollments')->orderBy('enrollments_count')->first()
            ?? $course->groups()->create(['name' => __('Groupe 1'), 'trainer_id' => $course->owner_id]);
    }
}
