<?php

namespace App\Domain\Learning\Rules;

/** Une évaluation doit être réussie avec une note minimale sur 20. */
final class ScoreAtLeast implements Condition
{
    public function __construct(public readonly int $evaluationId, public readonly float $min) {}

    public function isSatisfiedBy(LearnerFacts $facts): bool
    {
        $score = $facts->bestScore($this->evaluationId);

        return $score !== null && $score >= $this->min;
    }

    public function explain(LearnerFacts $facts, RuleLabels $labels): array
    {
        return [
            'type' => 'score_at_least',
            'satisfied' => $this->isSatisfiedBy($facts),
            'label' => $labels->evaluation($this->evaluationId),
            'min' => $this->min,
            'score' => $facts->bestScore($this->evaluationId),
        ];
    }

    public function leaves(): array
    {
        return [$this];
    }
}
