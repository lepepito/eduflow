<?php

use App\Domain\Assessment\Actions\SaveAnswers;
use App\Domain\Assessment\Actions\StartAttempt;
use App\Domain\Assessment\Actions\SubmitAttempt;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Assessment\Models\ExamRoom;
use App\Domain\Assessment\Models\Question;
use App\Domain\Assessment\Models\QuestionBank;
use App\Domain\Catalog\Actions\EnrollLearner;
use App\Domain\Catalog\Models\Course;
use App\Domain\Content\Models\Media;
use App\Domain\Grades\Enums\GradeStatus;
use App\Domain\Grades\Models\Grade;
use App\Domain\Identity\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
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

/** Une salle pour l'épreuve, avec son surveillant. */
function examRoom(Evaluation $evaluation, ?User $proctor = null): ExamRoom
{
    return $evaluation->rooms()->create([
        'name' => 'Amphi 1',
        'capacity' => 30,
        'proctor_id' => ($proctor ?? member($evaluation->course, Role::Proctor))->id,
    ]);
}

/** Adresse signée d'une copie, telle que la page d'examen la reçoit. */
function examLink(string $name, Attempt $attempt): string
{
    return URL::signedRoute("exam.{$name}", $attempt, absolute: false);
}

/** Lot de réponses tel que l'envoie le navigateur. */
function batch(Attempt $attempt, int $count, int $seq = 1, string $choice = 'a'): array
{
    return $attempt->questions()->limit($count)->pluck('question_id')
        ->map(fn (int $id) => [
            'question_id' => $id,
            'value' => ['choice' => $choice],
            'seq' => $seq,
            'client_at' => now()->toIso8601String(),
        ])->all();
}

/** Copie remise avec une seule question ouverte sur 5 points. */
function submittedOpenCopy(Course $course, array $attributes = []): Attempt
{
    $attempt = startedAttempt(evaluation($course, closed: 0, open: 1, attributes: $attributes));
    $question = $attempt->questions()->first();
    app(SaveAnswers::class)($attempt->id, [['question_id' => $question->question_id, 'value' => ['text' => 'Ma réponse'], 'seq' => 1]]);
    app(SubmitAttempt::class)($attempt);

    return $attempt->fresh();
}

function publishedGrade(Course $course, float $value, ?int $evaluationId = null): Grade
{
    return Grade::create([
        'user_id' => enrolled($course)->id,
        'course_id' => $course->id,
        'evaluation_id' => $evaluationId,
        'value' => $value,
        'status' => GradeStatus::Published,
        'published_at' => now(),
    ]);
}

/**
 * Un fichier déjà envoyé, vidéo ou document.
 *
 * @param  array<string, mixed>  $attributes
 */
function media(User $owner, string $kind = 'video', array $attributes = []): Media
{
    $extension = $kind === 'video' ? 'mp4' : 'pdf';
    Storage::disk('local')->put("media/{$kind}-1.{$extension}", 'contenu');

    return Media::create([
        'institution_id' => $owner->institution_id,
        'owner_id' => $owner->id,
        'kind' => $kind,
        'title' => 'Ma ressource',
        'path' => "media/{$kind}-1.{$extension}",
        'mime' => $kind === 'video' ? 'video/mp4' : 'application/pdf',
        'size' => 7,
        ...$attributes,
    ])->fresh();
}
