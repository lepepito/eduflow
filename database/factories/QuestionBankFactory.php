<?php

namespace Database\Factories;

use App\Domain\Assessment\Models\QuestionBank;
use App\Domain\Catalog\Models\Course;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<QuestionBank> */
class QuestionBankFactory extends Factory
{
    protected $model = QuestionBank::class;

    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'institution_id' => fn (array $a) => Course::withoutGlobalScopes()->find($a['course_id'])->institution_id,
            'owner_id' => fn (array $a) => Course::withoutGlobalScopes()->find($a['course_id'])->owner_id,
            'title' => 'Banque de test',
        ];
    }
}
