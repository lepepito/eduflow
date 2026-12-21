<?php

namespace App\Domain\Assessment\Services;

use Illuminate\Support\Str;

/**
 * Repère les copies qui se ressemblent trop (C8). Le résultat est un indice pour le jury,
 * jamais une sanction.
 */
final class SimilarityDetector
{
    private const MIN_SHARED_ERRORS = 3;

    private const MIN_WORDS = 60;

    private const NGRAM = 5;

    /**
     * Deux bons élèves donnent les mêmes bonnes réponses : cela ne prouve rien. Deux copies qui font
     * les mêmes erreurs, avec les mêmes mauvaises réponses, sont bien plus suspectes.
     *
     * @param  array<int, string>  $a  id de question => empreinte de la mauvaise réponse
     * @param  array<int, string>  $b
     * @return array{score: float, shared: int}|null
     */
    public function sharedErrors(array $a, array $b): ?array
    {
        $shared = count(array_intersect_assoc($a, $b));
        $either = count($a + $b);

        if ($shared < self::MIN_SHARED_ERRORS || $shared / $either < 0.5) {
            return null;
        }

        return ['score' => round($shared / $either * 100, 1), 'shared' => $shared];
    }

    /** Ressemblance de deux textes, en pourcentage : part des suites de cinq mots en commun (Jaccard). */
    public function textSimilarity(string $a, string $b): float
    {
        [$x, $y] = [$this->shingles($a), $this->shingles($b)];

        if ($x === [] || $y === []) {
            return 0.0;
        }

        $common = count(array_intersect_key($x, $y));

        return round($common / (count($x) + count($y) - $common) * 100, 1);
    }

    /** @return array<string, true> */
    private function shingles(string $text): array
    {
        $words = preg_split('/[^a-z0-9]+/', Str::of($text)->ascii()->lower()->toString(), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // Trop court, un texte se ressemble par hasard.
        if (count($words) < self::MIN_WORDS) {
            return [];
        }

        $shingles = [];

        for ($i = 0; $i <= count($words) - self::NGRAM; $i++) {
            $shingles[implode(' ', array_slice($words, $i, self::NGRAM))] = true;
        }

        return $shingles;
    }
}
