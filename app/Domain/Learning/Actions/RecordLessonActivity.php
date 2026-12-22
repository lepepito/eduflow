<?php

namespace App\Domain\Learning\Actions;

use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Enrollment;
use App\Domain\Catalog\Models\Lesson;
use App\Domain\Learning\Events\ProgressMade;
use App\Domain\Learning\Models\LessonProgress;
use App\Models\User;

/** Enregistre le temps passé, la position de lecture et la fin d'une leçon (A4). */
final class RecordLessonActivity
{
    /** Un signal arrive toutes les 10 s ; au-delà de cette durée, on considère que l'apprenant était absent. */
    private const MAX_SECONDS_PER_PING = 30;

    public function __construct(private readonly RefreshCourseProgress $refreshProgress) {}

    public function __invoke(
        User $user,
        Course $course,
        Lesson $lesson,
        int $secondsSpent = 0,
        ?float $videoPosition = null,
        bool $completed = false,
    ): LessonProgress {
        $progress = LessonProgress::firstOrNew(
            ['user_id' => $user->id, 'lesson_key' => $lesson->key],
            ['course_id' => $course->id, 'time_spent_s' => 0],
        );

        $progress->time_spent_s += max(0, min($secondsSpent, self::MAX_SECONDS_PER_PING));

        if ($videoPosition !== null) {
            $progress->video_position_s = $videoPosition;
        }

        $newlyCompleted = $completed && $progress->completed_at === null;

        if ($newlyCompleted) {
            $progress->completed_at = now();
            $progress->status = 'completed';
        }

        $progress->save();

        Enrollment::where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->update(['last_activity_at' => now()]);

        if ($newlyCompleted) {
            ($this->refreshProgress)($course, $user);
            ProgressMade::dispatch($user, $course);
        }

        return $progress;
    }
}
