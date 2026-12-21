<?php

namespace App\Domain\Learning\Rules;

/** NON : la condition ne doit pas être remplie. */
final class Not implements Condition
{
    public function __construct(private readonly Condition $condition) {}

    public function isSatisfiedBy(LearnerFacts $facts): bool
    {
        return ! $this->condition->isSatisfiedBy($facts);
    }

    public function explain(LearnerFacts $facts, RuleLabels $labels): array
    {
        return [
            'type' => 'not',
            'satisfied' => $this->isSatisfiedBy($facts),
            'children' => [$this->condition->explain($facts, $labels)],
        ];
    }

    public function leaves(): array
    {
        return $this->condition->leaves();
    }
}
