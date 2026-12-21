<?php

namespace App\Domain\Learning\Rules;

/** ET : toutes les conditions doivent être remplies. */
final class AllOf implements Condition
{
    /** @param list<Condition> $conditions */
    public function __construct(private readonly array $conditions) {}

    public function isSatisfiedBy(LearnerFacts $facts): bool
    {
        foreach ($this->conditions as $condition) {
            if (! $condition->isSatisfiedBy($facts)) {
                return false;
            }
        }

        return true;
    }

    public function explain(LearnerFacts $facts, RuleLabels $labels): array
    {
        return [
            'type' => 'all',
            'satisfied' => $this->isSatisfiedBy($facts),
            'children' => array_map(fn (Condition $c) => $c->explain($facts, $labels), $this->conditions),
        ];
    }

    public function leaves(): array
    {
        return array_merge([], ...array_map(fn (Condition $c) => $c->leaves(), $this->conditions));
    }
}
