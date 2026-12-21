<?php

namespace App\Http\Presenters;

use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Enrollment;

final class CoursePresenter
{
    /** Relations à charger pour afficher une carte de cours sans requête supplémentaire. */
    public const WITH = ['owner:id,name', 'institution:id,name,city'];

    /** @return array<string, mixed> */
    public static function card(Course $course): array
    {
        return [
            'slug' => $course->slug,
            'title' => $course->title,
            'code' => $course->code,
            'cover' => $course->cover,
            'subject' => $course->subject,
            'summary' => $course->summary,
            'hours' => $course->hours,
            'price_cents' => $course->price_cents,
            'owner' => $course->owner?->name,
            'institution' => $course->institution?->name,
        ];
    }

    /** @return array<string, mixed> */
    public static function enrollment(Enrollment $enrollment): array
    {
        return [
            'course' => self::card($enrollment->course),
            'status' => $enrollment->status,
            'waitlist_position' => $enrollment->waitlist_position,
            'percent' => $enrollment->progress_percent,
            'last_activity_at' => $enrollment->last_activity_at,
            'completed_at' => $enrollment->completed_at,
            'ends_at' => $enrollment->ends_at,
        ];
    }
}
