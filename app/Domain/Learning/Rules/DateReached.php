<?php

namespace App\Domain\Learning\Rules;

use Carbon\CarbonImmutable;

/** Le contenu s'ouvre à une date donnée. */
final class DateReached implements Condition
{
    public function __construct(public readonly CarbonImmutable $date) {}

    public function isSatisfiedBy(LearnerFacts $facts): bool
    {
        return $facts->now()->greaterThanOrEqualTo($this->date);
    }

    public function explain(LearnerFacts $facts, RuleLabels $labels): array
    {
        return [
            'type' => 'date_reached',
            'satisfied' => $this->isSatisfiedBy($facts),
            'date' => $this->date->toIso8601String(),
        ];
    }

    public function leaves(): array
    {
        return [$this];
    }
}
