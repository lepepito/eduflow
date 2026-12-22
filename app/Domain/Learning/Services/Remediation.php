<?php

namespace App\Domain\Learning\Services;

use App\Domain\Assessment\Enums\AttemptStatus;
use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Lesson;
use App\Domain\Grades\Models\Grade;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Que revoir, d'après les questions ratées (A5) : chaque question a un thème, chaque leçon dit les thèmes
 * qu'elle explique. Un thème à peine réussi renvoie vers ses leçons.
 */
final class Remediation
{
    /** Part des points d'un thème sous laquelle il est à revoir. */
    private const WEAK_BELOW = 0.6;

    /**
     * Après une copie : ses thèmes ratés, du plus faible au moins faible.
     *
     * @return Collection<int, array{theme: string, percent: int, lessons: non-empty-list<array{key: string, title: string}>}>
     */
    public function after(Attempt $attempt): Collection
    {
        return $this->advise($attempt->evaluation->course, $this->shares($attempt));
    }

    /**
     * Dans tout un cours : la dernière copie qui porte sur un thème fait foi.
     *
     * @return Collection<int, array{theme: string, percent: int, lessons: non-empty-list<array{key: string, title: string}>}>
     */
    public function in(Course $course, User $learner): Collection
    {
        // Le corrigé d'un examen n'est connu qu'une fois sa note publiée.
        $published = Grade::published()->where('user_id', $learner->id)->where('course_id', $course->id)->whereNotNull('attempt_id')->pluck('attempt_id');
        $shares = Attempt::where('user_id', $learner->id)
            ->where('status', AttemptStatus::Graded)
            ->whereHas('evaluation', fn ($q) => $q->where('course_id', $course->id))
            ->where(fn ($q) => $q->whereIn('id', $published)->orWhereHas('evaluation', fn ($e) => $e->where('kind', EvaluationKind::Quiz)))
            ->oldest('submitted_at')
            ->get()
            ->reduce(fn (Collection $known, Attempt $attempt) => $known->merge($this->shares($attempt)), collect());

        return $this->advise($course, $shares);
    }

    /** @return Collection<string, float> thème => part des points obtenus */
    private function shares(Attempt $attempt): Collection
    {
        return $attempt->questions()->with('question:id,theme')->get()
            ->whereNotNull('score')
            ->groupBy('question.theme')
            ->map(fn (Collection $items) => $items->sum('score') / max(0.01, $items->sum('points')));
    }

    /**
     * @param  Collection<string, float>  $shares
     * @return Collection<int, array{theme: string, percent: int, lessons: non-empty-list<array{key: string, title: string}>}>
     */
    private function advise(Course $course, Collection $shares): Collection
    {
        $lessons = $course->currentVersion?->lessons()->whereNotNull('lessons.themes')->get(['lessons.id', 'lessons.key', 'lessons.title', 'lessons.themes']) ?? collect();

        return $shares->filter(fn (float $share) => $share < self::WEAK_BELOW)
            ->sort()
            ->map(fn (float $share, string $theme) => [
                'theme' => $theme,
                'percent' => (int) round($share * 100),
                'lessons' => array_values($lessons
                    ->filter(fn (Lesson $lesson) => in_array($theme, $lesson->themes ?? [], true))
                    ->map(fn (Lesson $lesson) => ['key' => $lesson->key, 'title' => $lesson->title])
                    ->all()),
            ])
            ->filter(fn (array $advice) => $advice['lessons'] !== [])
            ->values();
    }
}
