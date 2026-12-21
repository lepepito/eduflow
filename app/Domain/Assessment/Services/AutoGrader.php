<?php

namespace App\Domain\Assessment\Services;

use App\Domain\Assessment\Enums\QuestionType;
use App\Domain\Assessment\Models\Question;
use Illuminate\Support\Str;

/** Corrige les questions fermées (C7). */
final class AutoGrader
{
    /**
     * Part de la question réussie, de 0 à 1, ou null si elle attend un correcteur.
     *
     * @param  array<string, mixed>|null  $answer
     */
    public function ratio(Question $question, ?array $answer): ?float
    {
        if ($this->isBlank($answer)) {
            // Une réponse vide vaut zéro : aucun correcteur n'a à la lire.
            return 0.0;
        }

        $solution = $question->solution ?? [];

        return match ($question->type) {
            QuestionType::Single => ($answer['choice'] ?? null) === $solution['choice'] ? 1.0 : 0.0,
            QuestionType::TrueFalse => ($answer['value'] ?? null) === $solution['value'] ? 1.0 : 0.0,
            QuestionType::Multiple => $this->multiple($solution['choices'], (array) ($answer['choices'] ?? [])),
            QuestionType::Cloze => $this->cloze($solution['blanks'], (array) ($answer['blanks'] ?? [])),
            QuestionType::Matching => $this->matching($solution['pairs'], (array) ($answer['pairs'] ?? [])),
            QuestionType::Open, QuestionType::Code, QuestionType::File => null,
        };
    }

    /** @param array<string, mixed>|null $answer */
    public function isBlank(?array $answer): bool
    {
        if ($answer === null) {
            return true;
        }

        foreach ($answer as $value) {
            foreach (is_array($value) ? $value : [$value] as $part) {
                if (is_bool($part) || trim($this->text($part)) !== '') {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Chaque bonne case compte, chaque mauvaise case en annule une : tout cocher ne rapporte rien.
     *
     * @param  list<string>  $expected
     * @param  array<array-key, mixed>  $given
     */
    private function multiple(array $expected, array $given): float
    {
        $given = array_unique(array_map($this->text(...), $given));
        $right = count(array_intersect($given, $expected));
        $wrong = count(array_diff($given, $expected));

        return max(0.0, ($right - $wrong) / count($expected));
    }

    /**
     * @param  array<string, list<string>>  $expected  variantes acceptées pour chaque trou
     * @param  array<array-key, mixed>  $given
     */
    private function cloze(array $expected, array $given): float
    {
        $right = 0;

        foreach ($expected as $blank => $accepted) {
            $answer = $this->normalize($this->text($given[$blank] ?? null));

            if (in_array($answer, array_map($this->normalize(...), $accepted), true)) {
                $right++;
            }
        }

        return $right / count($expected);
    }

    /**
     * @param  array<string, string>  $expected
     * @param  array<array-key, mixed>  $given
     */
    private function matching(array $expected, array $given): float
    {
        $right = count(array_filter($expected, fn (string $target, string $source) => ($given[$source] ?? null) === $target, ARRAY_FILTER_USE_BOTH));

        return $right / count($expected);
    }

    /** Une réponse vient du navigateur : on n'en garde que ce qui est un texte ou un nombre. */
    private function text(mixed $value): string
    {
        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : '';
    }

    /** Majuscules, accents et espaces en trop ne font pas perdre de points. */
    private function normalize(string $text): string
    {
        return Str::of($text)->ascii()->lower()->squish()->toString();
    }
}
