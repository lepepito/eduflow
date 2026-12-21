<?php

namespace App\Domain\Learning\Rules;

/** OU : une seule condition suffit. */
final class AnyOf implements Condition
{
    /** @param list<Condition> $conditions */
    public function __construct(private readonly array $conditions) {}

    public function isSatisfiedBy(LearnerFacts $facts): bool
    {
        foreach ($this->conditions as $condition) {
            if ($condition->isSatisfiedBy($facts)) {
                return true;
            }
        }

        return $this->conditions === [];
    }

    public function explain(LearnerFacts $facts, RuleLabels $labels): array
    {
        return [
            'type' => 'any',
            'satisfied' => $this->isSatisfiedBy($facts),
            'children' => array_map(fn (Condition $c) => $c->explain($facts, $labels), $this->conditions),
        ];
    }

    public function leaves(): array
    {
        return array_merge([], ...array_map(fn (Condition $c) => $c->leaves(), $this->conditions));
    }
}
