<?php

namespace App\Domain\Learning\Rules;

use Carbon\CarbonImmutable;

/**
 * Transforme la règle JSON stockée sur un module, une leçon ou une évaluation en arbre de conditions.
 *
 * Exemple pour A ET (B OU C) :
 *   {"all": [{"lesson_completed": "A"}, {"any": [{"score_at_least": {"evaluation": 3, "min": 12}}, {"lesson_completed": "C"}]}]}
 */
final class RuleParser
{
    /** @param array<string, mixed>|null $rule */
    public static function parse(?array $rule): Condition
    {
        // Sans règle, le contenu est ouvert : un ET vide est toujours vrai.
        if ($rule === null || $rule === []) {
            return new AllOf([]);
        }

        if (count($rule) !== 1) {
            throw new InvalidRule('Un nœud de règle contient exactement un opérateur.');
        }

        $operator = (string) array_key_first($rule);
        $value = $rule[$operator];

        return match ($operator) {
            'all' => new AllOf(self::parseList($value)),
            'any' => new AnyOf(self::parseList($value)),
            'not' => new Not(self::parse(self::expectArray($value))),
            'lesson_completed' => new LessonCompleted((string) $value),
            'score_at_least' => new ScoreAtLeast((int) self::expectArray($value)['evaluation'], (float) $value['min']),
            'date_reached' => new DateReached(CarbonImmutable::parse((string) $value)),
            default => throw new InvalidRule("Opérateur de règle inconnu : {$operator}."),
        };
    }

    /** @return list<Condition> */
    private static function parseList(mixed $value): array
    {
        return array_map(fn ($child) => self::parse(self::expectArray($child)), array_values(self::expectArray($value)));
    }

    /** @return array<array-key, mixed> */
    private static function expectArray(mixed $value): array
    {
        return is_array($value) ? $value : throw new InvalidRule('Structure de règle invalide.');
    }
}
