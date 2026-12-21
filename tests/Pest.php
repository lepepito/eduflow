<?php

use App\Domain\Assessment\Actions\StartAttempt;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Assessment\Models\Question;
use App\Domain\Assessment\Models\QuestionBank;
use App\Domain\Catalog\Actions\EnrollLearner;
use App\Domain\Catalog\Models\Course;
use App\Domain\Identity\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

/** Un membre de l'établissement du cours, avec le rôle demandé. */
function member(Course $course, Role $role = Role::Learner): User
{
    return User::factory()->role($role)->create(['institution_id' => $course->institution_id]);
}

function enrolled(Course $course): User
{
    $learner = member($course);
    app(EnrollLearner::class)($learner, $course);

    return $learner;
}

/**
 * Une évaluation prête, alimentée par une banque de questions neuves.
 *
 * @param  array<string, mixed>  $attributes
 */
function evaluation(Course $course, int $closed = 5, int $open = 0, array $attributes = []): Evaluation
{
    $bank = QuestionBank::factory()->create(['course_id' => $course->id]);
    Question::factory()->count($closed)->create(['bank_id' => $bank->id, 'theme' => 'Fermées']);
    Question::factory()->open()->count($open)->create(['bank_id' => $bank->id, 'theme' => 'Ouvertes']);

    return Evaluation::factory()->create([
        'course_id' => $course->id,
        'draw_rules' => array_values(array_filter([
            $closed ? ['bank_id' => $bank->id, 'theme' => 'Fermées', 'difficulty' => null, 'count' => $closed] : null,
            $open ? ['bank_id' => $bank->id, 'theme' => 'Ouvertes', 'difficulty' => null, 'count' => $open] : null,
        ])),
        ...$attributes,
    ]);
}

function startedAttempt(Evaluation $evaluation, ?User $learner = null): Attempt
{
    return app(StartAttempt::class)($evaluation, $learner ?? enrolled($evaluation->course));
}
