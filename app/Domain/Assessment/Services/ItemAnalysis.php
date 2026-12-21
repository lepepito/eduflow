<?php

namespace App\Domain\Assessment\Services;

use Illuminate\Support\Collection;

/** Statistiques d'une épreuve et de ses questions (C8, E4). */
final class ItemAnalysis
{
    /**
     * Difficulté : part moyenne de points obtenus. Discrimination : corrélation entre la réussite à la
     * question et la note au reste de la copie. Proche de 1, la question sépare bien ceux qui savent
     * de ceux qui ne savent pas ; négative, elle piège les bons candidats et mérite d'être relue.
     *
     * @param  Collection<int, array<int, float>>  $copies  pour chaque copie : id de question => part réussie (0 à 1)
     * @return list<array{question_id: int, count: int, difficulty: float, discrimination: float|null}>
     */
    public function items(Collection $copies): array
    {
        $questionIds = $copies->flatMap(fn (array $copy) => array_keys($copy))->unique()->sort()->values();

        return $questionIds->map(function (int $id) use ($copies): array {
            $item = $rest = [];

            foreach ($copies as $copy) {
                if (isset($copy[$id]) && count($copy) > 1) {
                    $item[] = $copy[$id];
                    // La question elle-même est exclue du total, sinon elle serait corrélée à elle-même.
                    $rest[] = (array_sum($copy) - $copy[$id]) / (count($copy) - 1);
                }
            }

            return [
                'question_id' => $id,
                'count' => count($item),
                'difficulty' => $item === [] ? 0.0 : round(array_sum($item) / count($item), 3),
                'discrimination' => $this->correlation($item, $rest),
            ];
        })->all();
    }

    /**
     * @param  Collection<int, float>  $scores
     * @return array<string, mixed>
     */
    public function summary(Collection $scores): array
    {
        $mean = (float) $scores->avg();

        return [
            'count' => $scores->count(),
            'mean' => round($mean, 2),
            'median' => round((float) $scores->median(), 2),
            'deviation' => round(sqrt((float) $scores->map(fn (float $s) => ($s - $mean) ** 2)->avg()), 2),
            'pass_rate' => $scores->isEmpty() ? 0 : round($scores->filter(fn (float $s) => $s >= 10)->count() / $scores->count() * 100),
            // Dix classes de deux points : [0, 2[, [2, 4[ … [18, 20].
            'distribution' => array_map(
                fn (int $i) => $scores->filter(fn (float $s) => min(9, (int) floor($s / 2)) === $i)->count(),
                range(0, 9),
            ),
        ];
    }

    /**
     * @param  list<float>  $x
     * @param  list<float>  $y
     */
    private function correlation(array $x, array $y): ?float
    {
        $n = count($x);

        if ($n < 5) {
            return null;
        }

        [$mx, $my] = [array_sum($x) / $n, array_sum($y) / $n];
        $cov = $vx = $vy = 0.0;

        for ($i = 0; $i < $n; $i++) {
            $cov += ($x[$i] - $mx) * ($y[$i] - $my);
            $vx += ($x[$i] - $mx) ** 2;
            $vy += ($y[$i] - $my) ** 2;
        }

        return $vx < 1e-9 || $vy < 1e-9 ? null : round($cov / sqrt($vx * $vy), 3);
    }
}
