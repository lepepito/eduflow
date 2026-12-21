<?php

namespace Database\Factories;

use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Enums\EvaluationStatus;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Catalog\Models\Course;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Evaluation> */
class EvaluationFactory extends Factory
{
    protected $model = Evaluation::class;

    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'created_by' => fn (array $a) => Course::withoutGlobalScopes()->find($a['course_id'])->owner_id,
            'title' => 'Examen final',
            'kind' => EvaluationKind::Exam,
            'status' => EvaluationStatus::Ready,
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHours(4),
            'duration_min' => 60,
            'draw_rules' => [],
        ];
    }
}
