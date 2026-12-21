<?php

namespace Database\Factories;

use App\Domain\Assessment\Enums\QuestionType;
use App\Domain\Assessment\Models\Question;
use App\Domain\Assessment\Models\QuestionBank;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Question> */
class QuestionFactory extends Factory
{
    protected $model = Question::class;

    /** Par défaut : un choix unique dont la bonne réponse est « a ». */
    public function definition(): array
    {
        return [
            'bank_id' => QuestionBank::factory(),
            'type' => QuestionType::Single,
            'theme' => 'Général',
            'difficulty' => 2,
            'points' => 1,
            'statement' => fake()->sentence().' ?',
            'options' => ['choices' => array_map(
                fn (string $id) => ['id' => $id, 'text' => fake()->words(3, true)],
                ['a', 'b', 'c', 'd'],
            )],
            'solution' => ['choice' => 'a'],
        ];
    }

    public function open(float $points = 5): static
    {
        return $this->state([
            'type' => QuestionType::Open,
            'points' => $points,
            'options' => null,
            'solution' => null,
            'rubric' => [['label' => 'Justesse', 'points' => $points]],
        ]);
    }
}
