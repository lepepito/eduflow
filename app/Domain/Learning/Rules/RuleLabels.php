<?php

namespace App\Domain\Learning\Rules;

/** Traduit les références d'une règle en titres lisibles. */
class RuleLabels
{
    /**
     * @param  array<string, string>  $lessons  clé de leçon => titre
     * @param  array<int, string>  $evaluations  id d'évaluation => titre
     */
    public function __construct(private readonly array $lessons = [], private readonly array $evaluations = []) {}

    public function lesson(string $key): string
    {
        return $this->lessons[$key] ?? __('Leçon supprimée');
    }

    public function evaluation(int $id): string
    {
        return $this->evaluations[$id] ?? __('Évaluation supprimée');
    }
}
