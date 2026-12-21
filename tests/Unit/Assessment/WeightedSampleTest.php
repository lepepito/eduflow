<?php

use App\Domain\Assessment\Services\QuestionDrawer;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

$sample = fn (array $pool, int $count, int $seed) => (new QuestionDrawer)
    ->weightedSample($pool, $count, new Randomizer(new Xoshiro256StarStar($seed)));

it('rejoue exactement le même tirage avec la même graine', function () use ($sample) {
    $pool = array_fill_keys(range(1, 50), 1);

    expect($sample($pool, 10, 42))->toBe($sample($pool, 10, 42))
        ->and($sample($pool, 10, 42))->not->toBe($sample($pool, 10, 43));
});

it('tire sans remise', function () use ($sample) {
    $ids = $sample(array_fill_keys(range(1, 20), 3), 20, 7);

    expect(array_unique($ids))->toHaveCount(20);
});

it('favorise les questions de poids élevé', function () use ($sample) {
    $wins = 0;

    for ($seed = 1; $seed <= 2000; $seed++) {
        $wins += $sample([1 => 1, 2 => 4], 1, $seed) === [2] ? 1 : 0;
    }

    // Un poids de 4 contre 1 doit gagner 4 fois sur 5.
    expect($wins / 2000)->toBeGreaterThan(0.77)->toBeLessThan(0.83);
});
