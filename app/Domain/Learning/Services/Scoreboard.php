<?php

namespace App\Domain\Learning\Services;

use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Catalog\Enums\LessonType;
use App\Domain\Catalog\Models\Course;
use App\Domain\Community\Models\ForumThread;
use App\Domain\Learning\Models\LessonProgress;
use App\Domain\Live\Models\LiveSession;
use App\Domain\Live\Services\AttendanceSheet;
use App\Models\User;

/**
 * Les points d'un apprenant dans un cours (E3).
 *
 * Rien n'est stocké : les points se déduisent de ce qu'il a fait. Changer le barème ou refaire une action
 * ne peut donc pas fausser le total.
 */
final class Scoreboard
{
    /** Barème proposé quand un formateur active les points. */
    public const DEFAULTS = ['lesson' => 10, 'quiz' => 30, 'solution' => 20, 'live' => 15];

    public function __construct(private readonly AttendanceSheet $attendance) {}

    /** @return array{lesson: int, quiz: int, solution: int, live: int} */
    public function counts(User $learner, Course $course): array
    {
        return [
            'lesson' => $this->lessons($learner, $course),
            'quiz' => Attempt::where('user_id', $learner->id)
                ->whereHas('evaluation', fn ($q) => $q->where('course_id', $course->id)
                    ->where('kind', EvaluationKind::Quiz)
                    ->whereColumn('attempts.score', '>=', 'evaluations.pass_score'))
                ->distinct()
                ->count('evaluation_id'),
            // Répondre à sa propre question ne rapporte rien.
            'solution' => ForumThread::where('course_id', $course->id)
                ->where('user_id', '!=', $learner->id)
                ->whereHas('solution', fn ($q) => $q->where('user_id', $learner->id)->whereNull('hidden_at'))
                ->count(),
            'live' => $this->attended($learner, $course),
        ];
    }

    /** @param array<string, int> $counts */
    public function total(Course $course, array $counts): int
    {
        return (int) collect($counts)->sum(fn (int $count, string $reason) => $count * ($course->points[$reason] ?? 0));
    }

    private function lessons(User $learner, Course $course): int
    {
        // Un quiz a ses propres points.
        $keys = $course->currentVersion?->lessons()->where('type', '!=', LessonType::Quiz)->pluck('lessons.key') ?? collect();

        return LessonProgress::where('user_id', $learner->id)->whereIn('lesson_key', $keys)->whereNotNull('completed_at')->count();
    }

    private function attended(User $learner, Course $course): int
    {
        return LiveSession::where('course_id', $course->id)
            ->whereNotNull('closed_at')
            ->whereHas('attendances', fn ($q) => $q->where('user_id', $learner->id))
            ->with(['attendances' => fn ($q) => $q->where('user_id', $learner->id)])
            ->get()
            ->filter(fn (LiveSession $session) => $session->attendances->first()->seconds >= $this->attendance->length($session) * AttendanceSheet::PRESENT_FROM)
            ->count();
    }
}
