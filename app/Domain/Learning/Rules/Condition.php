<?php

namespace App\Domain\Learning\Rules;

/**
 * Une règle de déblocage est un arbre de conditions (pattern Composite) : les nœuds
 * AllOf, AnyOf et Not combinent des feuilles, et s'évaluent tous de la même façon.
 */
interface Condition
{
    public function isSatisfiedBy(LearnerFacts $facts): bool;

    /**
     * Arbre lisible par l'interface : ce qui est fait et ce qui manque.
     *
     * @return array<string, mixed>
     */
    public function explain(LearnerFacts $facts, RuleLabels $labels): array;

    /**
     * Feuilles de l'arbre, pour contrôler les références à la publication.
     *
     * @return list<Condition>
     */
    public function leaves(): array;
}
