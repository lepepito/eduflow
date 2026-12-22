<?php

namespace App\Domain\Learning\Services;

use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Grades\Models\Grade;
use App\Domain\Learning\Models\LessonProgress;
use App\Domain\Learning\Rules\LearnerFacts;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Les faits d'un apprenant, lus en base une seule fois par requête.
 *
 * Un quiz compte dès qu'il est corrigé ; un examen ou un devoir ne compte
 * qu'une fois sa note publiée par le jury.
 */
final class DatabaseLearnerFacts implements LearnerFacts
{
    /** @var array<string, bool>|null */
    private ?array $completed = null;

    /** @var array<int, float>|null */
    private ?array $scores = null;

    public function __construct(private readonly User $user) {}

    public function hasCompletedLesson(string $lessonKey): bool
    {
        $this->completed ??= LessonProgress::where('user_id', $this->user->id)
            ->whereNotNull('completed_at')
            ->pluck('lesson_key')
            ->mapWithKeys(fn (string $key) => [$key => true])
            ->all();

        return isset($this->completed[$lessonKey]);
    }

    public function bestScore(int $evaluationId): ?float
    {
        return $this->scores()[$evaluationId] ?? null;
    }

    public function now(): CarbonInterface
    {
        return now();
    }

    /** @return array<int, float> */
    private function scores(): array
    {
        if ($this->scores !== null) {
            return $this->scores;
        }

        $quizzes = Attempt::where('user_id', $this->user->id)
            ->whereNotNull('score')
            ->whereHas('evaluation', fn ($q) => $q->where('kind', EvaluationKind::Quiz))
            ->selectRaw('evaluation_id, MAX(score) as best')
            ->groupBy('evaluation_id')
            ->pluck('best', 'evaluation_id');

        $published = Grade::where('user_id', $this->user->id)
            ->published()
            ->whereNotNull('evaluation_id')
            ->pluck('value', 'evaluation_id');

        return $this->scores = $quizzes->union($published)->map(fn ($score) => (float) $score)->all();
    }
}
