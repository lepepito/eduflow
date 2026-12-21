<?php

namespace Database\Seeders\Demo;

use App\Domain\Assessment\Enums\QuestionType;

/** Petites fabriques pour écrire les questions de démonstration sur une ligne. */
final class QuestionBuilder
{
    /**
     * @param  list<string>  $choices  la bonne réponse en premier
     * @return array<string, mixed>
     */
    public static function one(string $theme, int $difficulty, string $statement, array $choices, string $why = ''): array
    {
        return self::choices(QuestionType::Single, $theme, $difficulty, $statement, [$choices[0]], array_slice($choices, 1), $why);
    }

    /**
     * @param  list<string>  $right
     * @param  list<string>  $wrong
     * @return array<string, mixed>
     */
    public static function many(string $theme, int $difficulty, string $statement, array $right, array $wrong, string $why = ''): array
    {
        return [...self::choices(QuestionType::Multiple, $theme, $difficulty, $statement, $right, $wrong, $why), 'points' => 2];
    }

    /** @return array<string, mixed> */
    public static function truth(string $theme, int $difficulty, string $statement, bool $value, string $why = ''): array
    {
        return self::question(QuestionType::TrueFalse, $theme, $difficulty, $statement, null, ['value' => $value], $why);
    }

    /**
     * @param  array<int, list<string>>  $blanks  variantes acceptées pour chaque trou [[1]], [[2]]…
     * @return array<string, mixed>
     */
    public static function gap(string $theme, int $difficulty, string $statement, array $blanks, string $why = ''): array
    {
        return [...self::question(QuestionType::Cloze, $theme, $difficulty, $statement, null, ['blanks' => $blanks], $why), 'points' => max(1, count($blanks))];
    }

    /**
     * @param  array<string, string>  $pairs
     * @return array<string, mixed>
     */
    public static function pairs(string $theme, int $difficulty, string $statement, array $pairs, string $why = ''): array
    {
        $left = $right = $solution = [];

        foreach (array_keys($pairs) as $i => $key) {
            $left[] = ['id' => "l{$i}", 'text' => $key];
            $right[] = ['id' => "r{$i}", 'text' => $pairs[$key]];
            $solution["l{$i}"] = "r{$i}";
        }

        return [...self::question(QuestionType::Matching, $theme, $difficulty, $statement, compact('left', 'right'), ['pairs' => $solution], $why), 'points' => 2];
    }

    /**
     * @param  array<string, float>  $rubric  critère => points
     * @return array<string, mixed>
     */
    public static function manual(QuestionType $type, string $theme, int $difficulty, string $statement, array $rubric, ?array $options = null, string $why = ''): array
    {
        return [
            ...self::question($type, $theme, $difficulty, $statement, $options, null, $why),
            'points' => array_sum($rubric),
            'rubric' => array_map(fn ($label, $points) => compact('label', 'points'), array_keys($rubric), $rubric),
        ];
    }

    /** @return array<string, mixed> */
    private static function choices(QuestionType $type, string $theme, int $difficulty, string $statement, array $right, array $wrong, string $why): array
    {
        $texts = [...$right, ...$wrong];
        // Ordre stable mais mélangé : la bonne réponse n'est pas toujours la première dans la banque.
        usort($texts, fn ($a, $b) => crc32($statement.$a) <=> crc32($statement.$b));
        $choices = array_map(fn ($text, $i) => ['id' => chr(97 + $i), 'text' => $text], $texts, array_keys($texts));
        $correct = array_values(array_column(array_filter($choices, fn ($c) => in_array($c['text'], $right, true)), 'id'));

        return self::question($type, $theme, $difficulty, $statement, ['choices' => $choices], $type === QuestionType::Single ? ['choice' => $correct[0]] : ['choices' => $correct], $why);
    }

    /** @return array<string, mixed> */
    private static function question(QuestionType $type, string $theme, int $difficulty, string $statement, ?array $options, ?array $solution, string $why): array
    {
        return compact('type', 'theme', 'difficulty', 'statement', 'options', 'solution') + ['explanation' => $why ?: null, 'points' => 1, 'weight' => 1, 'rubric' => null];
    }
}
