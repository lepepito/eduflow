<?php

namespace App\Domain\Learning\Rules;

/** Une leçon précise doit être terminée. */
final class LessonCompleted implements Condition
{
    public function __construct(public readonly string $lessonKey) {}

    public function isSatisfiedBy(LearnerFacts $facts): bool
    {
        return $facts->hasCompletedLesson($this->lessonKey);
    }

    public function explain(LearnerFacts $facts, RuleLabels $labels): array
    {
        return [
            'type' => 'lesson_completed',
            'satisfied' => $this->isSatisfiedBy($facts),
            'label' => $labels->lesson($this->lessonKey),
        ];
    }

    public function leaves(): array
    {
        return [$this];
    }
}
