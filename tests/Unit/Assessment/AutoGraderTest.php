<?php

use App\Domain\Assessment\Enums\QuestionType;
use App\Domain\Assessment\Models\Question;
use App\Domain\Assessment\Services\AutoGrader;
use Tests\TestCase;

uses(TestCase::class);

$ratio = fn (QuestionType $type, ?array $solution, ?array $answer) => (new AutoGrader)
    ->ratio(new Question(['type' => $type, 'solution' => $solution]), $answer);

it('corrige un choix unique', function () use ($ratio) {
    expect($ratio(QuestionType::Single, ['choice' => 'b'], ['choice' => 'b']))->toBe(1.0)
        ->and($ratio(QuestionType::Single, ['choice' => 'b'], ['choice' => 'a']))->toBe(0.0);
});

it('corrige un vrai ou faux', function () use ($ratio) {
    expect($ratio(QuestionType::TrueFalse, ['value' => false], ['value' => false]))->toBe(1.0)
        ->and($ratio(QuestionType::TrueFalse, ['value' => false], ['value' => true]))->toBe(0.0);
});

it('ne récompense pas celui qui coche tout', function (array $given, float $expected) use ($ratio) {
    expect($ratio(QuestionType::Multiple, ['choices' => ['a', 'c']], ['choices' => $given]))->toBe($expected);
})->with([
    'tout juste' => [['a', 'c'], 1.0],
    'la moitié' => [['a'], 0.5],
    'une juste, une fausse' => [['a', 'b'], 0.0],
    'tout coché' => [['a', 'b', 'c', 'd'], 0.0],
]);

it('accepte les variantes d\'un texte à trous sans tenir compte des accents', function () use ($ratio) {
    $solution = ['blanks' => ['1' => ['clé primaire', 'primary key'], '2' => ['INNER JOIN']]];

    expect($ratio(QuestionType::Cloze, $solution, ['blanks' => ['1' => ' Cle  Primaire ', '2' => 'inner join']]))->toBe(1.0)
        ->and($ratio(QuestionType::Cloze, $solution, ['blanks' => ['1' => 'primary key', '2' => 'left join']]))->toBe(0.5);
});

it('compte les paires justes d\'un appariement', function () use ($ratio) {
    $solution = ['pairs' => ['l1' => 'r1', 'l2' => 'r2', 'l3' => 'r3', 'l4' => 'r4']];

    expect($ratio(QuestionType::Matching, $solution, ['pairs' => ['l1' => 'r1', 'l2' => 'r3', 'l3' => 'r2', 'l4' => 'r4']]))->toBe(0.5);
});

it('laisse les réponses ouvertes à un correcteur, sauf si elles sont vides', function () use ($ratio) {
    expect($ratio(QuestionType::Open, null, ['text' => 'Une réponse rédigée.']))->toBeNull()
        ->and($ratio(QuestionType::Open, null, ['text' => '   ']))->toBe(0.0)
        ->and($ratio(QuestionType::Code, null, null))->toBe(0.0);
});

it('ne plante pas sur une réponse forgée', function (QuestionType $type, array $solution, array $answer) use ($ratio) {
    expect($ratio($type, $solution, $answer))->toBe(0.0);
})->with([
    [QuestionType::Cloze, ['blanks' => ['1' => ['SELECT']]], ['blanks' => ['1' => ['tableau']]]],
    [QuestionType::Multiple, ['choices' => ['a']], ['choices' => [['a'], 'b']]],
    [QuestionType::Single, ['choice' => 'a'], ['choice' => ['a']]],
    [QuestionType::Matching, ['pairs' => ['l1' => 'r1']], ['pairs' => 'texte']],
]);
