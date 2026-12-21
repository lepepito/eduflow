<?php

use App\Domain\Learning\Rules\InvalidRule;
use App\Domain\Learning\Rules\LearnerFacts;
use App\Domain\Learning\Rules\RuleLabels;
use App\Domain\Learning\Rules\RuleParser;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Un apprenant dont on décide tout. */
function facts(array $lessons = [], array $scores = [], string $now = '2027-01-15'): LearnerFacts
{
    return new class($lessons, $scores, $now) implements LearnerFacts
    {
        public function __construct(private array $lessons, private array $scores, private string $now) {}

        public function hasCompletedLesson(string $lessonKey): bool
        {
            return in_array($lessonKey, $this->lessons, true);
        }

        public function bestScore(int $evaluationId): ?float
        {
            return $this->scores[$evaluationId] ?? null;
        }

        public function now(): CarbonInterface
        {
            return CarbonImmutable::parse($this->now);
        }
    };
}

// Recette n°3 : les huit combinaisons de A ET (B OU C).
it('évalue A ET (B OU C) dans tous les cas', function (bool $a, bool $b, bool $c, bool $expected) {
    $rule = RuleParser::parse(['all' => [
        ['lesson_completed' => 'A'],
        ['any' => [['lesson_completed' => 'B'], ['lesson_completed' => 'C']]],
    ]]);

    $done = array_keys(array_filter(['A' => $a, 'B' => $b, 'C' => $c]));

    expect($rule->isSatisfiedBy(facts($done)))->toBe($expected);
})->with([
    'rien' => [false, false, false, false],
    'C seul' => [false, false, true, false],
    'B seul' => [false, true, false, false],
    'B et C sans A' => [false, true, true, false],
    'A seul' => [true, false, false, false],
    'A et C' => [true, false, true, true],
    'A et B' => [true, true, false, true],
    'A, B et C' => [true, true, true, true],
]);

it('ouvre un contenu sans règle', function () {
    expect(RuleParser::parse(null)->isSatisfiedBy(facts()))->toBeTrue();
});

it('demande une note minimale', function (?float $score, bool $expected) {
    $rule = RuleParser::parse(['score_at_least' => ['evaluation' => 7, 'min' => 12]]);

    expect($rule->isSatisfiedBy(facts(scores: $score === null ? [] : [7 => $score])))->toBe($expected);
})->with([[null, false], [11.99, false], [12.0, true], [18.5, true]]);

it('ouvre un contenu à partir d\'une date', function () {
    $rule = RuleParser::parse(['date_reached' => '2027-02-01']);

    expect($rule->isSatisfiedBy(facts(now: '2027-01-31')))->toBeFalse()
        ->and($rule->isSatisfiedBy(facts(now: '2027-02-01')))->toBeTrue();
});

it('sait nier une condition', function () {
    $rule = RuleParser::parse(['not' => ['lesson_completed' => 'A']]);

    expect($rule->isSatisfiedBy(facts()))->toBeTrue()
        ->and($rule->isSatisfiedBy(facts(['A'])))->toBeFalse();
});

it('explique ce qui manque', function () {
    $rule = RuleParser::parse(['all' => [['lesson_completed' => 'A'], ['lesson_completed' => 'B']]]);

    $tree = $rule->explain(facts(['A']), new RuleLabels(['A' => 'Introduction', 'B' => 'Jointures']));

    expect($tree['satisfied'])->toBeFalse()
        ->and($tree['children'][0])->toMatchArray(['label' => 'Introduction', 'satisfied' => true])
        ->and($tree['children'][1])->toMatchArray(['label' => 'Jointures', 'satisfied' => false]);
});

it('refuse une règle mal formée', function (array $rule) {
    RuleParser::parse($rule);
})->with([
    'opérateur inconnu' => [['peut_etre' => 'A']],
    'deux opérateurs' => [['lesson_completed' => 'A', 'date_reached' => '2027-01-01']],
    'enfant invalide' => [['all' => ['A']]],
])->throws(InvalidRule::class);
