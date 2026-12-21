<?php

use App\Domain\Assessment\Actions\SaveAnswers;
use App\Domain\Assessment\Actions\SubmitAttempt;
use App\Domain\Assessment\Enums\AttemptStatus;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Catalog\Models\Course;
use App\Domain\Certification\Enums\CertificateStatus;
use App\Domain\Certification\Models\Certificate;
use App\Domain\Grades\Actions\PublishGrades;
use App\Domain\Grades\Actions\RectifyGrade;
use App\Domain\Grades\Actions\SubmitCorrection;
use App\Domain\Grades\Actions\ValidateGrades;
use App\Domain\Grades\Enums\GradeStatus;
use App\Domain\Grades\Exceptions\PublishedGradeIsLocked;
use App\Domain\Grades\Models\Grade;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\ActivityLog;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->course = Course::factory()->published()->create();
    $this->manager = member($this->course, Role::Manager);
});

/** Copie remise avec une seule question ouverte sur 5 points. */
function submittedOpenCopy(Course $course, array $attributes = []): Attempt
{
    $attempt = startedAttempt(evaluation($course, closed: 0, open: 1, attributes: $attributes));
    $question = $attempt->questions()->first();
    app(SaveAnswers::class)($attempt, [['question_id' => $question->question_id, 'value' => ['text' => 'Ma réponse'], 'seq' => 1]]);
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

describe('correction', function () {
    it('attend un correcteur pour une question ouverte', function () {
        $attempt = submittedOpenCopy($this->course);

        expect($attempt->status)->toBe(AttemptStatus::Submitted)->and($attempt->score)->toBeNull();

        app(SubmitCorrection::class)($attempt->questions()->first(), $this->course->owner, 4);

        expect($attempt->fresh()->score)->toBe(16.0)
            ->and(Grade::sole()->status)->toBe(GradeStatus::Draft);
    });

    it('fait la moyenne de deux corrections proches', function () {
        $item = submittedOpenCopy($this->course, ['double_marking' => true])->questions()->first();
        [$first, $second] = [member($this->course, Role::Trainer), member($this->course, Role::Trainer)];

        app(SubmitCorrection::class)($item, $first, 3);
        expect($item->fresh()->score)->toBeNull();

        app(SubmitCorrection::class)($item, $second, 4);
        expect($item->fresh()->score)->toBe(3.5);
    });

    it('demande un arbitrage quand l\'écart est trop grand', function () {
        $item = submittedOpenCopy($this->course, ['double_marking' => true])->questions()->first();
        [$first, $second] = [member($this->course, Role::Trainer), member($this->course, Role::Trainer)];

        app(SubmitCorrection::class)($item, $first, 1);
        app(SubmitCorrection::class)($item, $second, 4.5);
        expect($item->fresh()->needs_arbitration)->toBeTrue()->and($item->fresh()->score)->toBeNull();

        // Un correcteur n'arbitre pas sa propre note.
        expect(fn () => app(SubmitCorrection::class)($item->fresh(), $first, 3))->toThrow(AuthorizationException::class);

        app(SubmitCorrection::class)($item->fresh(), $this->manager, 3);
        expect($item->fresh()->score)->toBe(3.0)->and($item->fresh()->needs_arbitration)->toBeFalse();
    });
});

describe('jury et publication', function () {
    it('ne publie que des notes validées par le jury', function () {
        $attempt = submittedOpenCopy($this->course);
        app(SubmitCorrection::class)($attempt->questions()->first(), $this->course->owner, 5);

        expect(app(PublishGrades::class)($this->course, $attempt->evaluation_id, $this->manager))->toBe(0);

        app(ValidateGrades::class)($this->course, $attempt->evaluation_id, $this->manager);
        expect(app(PublishGrades::class)($this->course, $attempt->evaluation_id, $this->manager))->toBe(1)
            ->and(Grade::sole()->status)->toBe(GradeStatus::Published)
            ->and($attempt->user->notifications()->count())->toBe(1);
    });

    it('calcule la note finale avec la formule pondérée du cours', function () {
        $exam = evaluation($this->course);
        $this->course->gradingComponents()->createMany([
            ['kind' => 'evaluation', 'evaluation_id' => $exam->id, 'label' => 'Examen', 'weight' => 70],
            ['kind' => 'participation', 'label' => 'Participation', 'weight' => 30],
        ]);
        $learner = enrolled($this->course);
        $learner->enrollments()->update(['progress_percent' => 50]);
        Grade::create(['user_id' => $learner->id, 'course_id' => $this->course->id, 'evaluation_id' => $exam->id, 'value' => 15, 'status' => GradeStatus::Validated]);

        app(PublishGrades::class)($this->course, $exam->id, $this->manager);

        // 15 × 0,7 + 10 × 0,3
        expect(Grade::finals()->sole()->value)->toBe(13.5);
    });

    it('délivre un certificat aux seuls apprenants reçus', function () {
        foreach ([14, 7] as $value) {
            Grade::create(['user_id' => enrolled($this->course)->id, 'course_id' => $this->course->id, 'value' => $value, 'status' => GradeStatus::Validated]);
        }

        app(PublishGrades::class)($this->course, null, $this->manager);

        expect(Certificate::count())->toBe(1);
    });
});

// Recette n°5 : toute rectification laisse une trace complète.
describe('rectification', function () {
    it('interdit de modifier directement une note publiée', function () {
        $grade = publishedGrade($this->course, 8);

        expect(fn () => $grade->update(['value' => 18]))->toThrow(PublishedGradeIsLocked::class)
            ->and(fn () => $grade->delete())->toThrow(PublishedGradeIsLocked::class)
            ->and($grade->fresh()->value)->toBe(8.0);
    });

    it('trace l\'ancienne valeur, la nouvelle, le motif et l\'auteur', function () {
        $grade = publishedGrade($this->course, 8);

        app(RectifyGrade::class)($grade, 9.5, 'Erreur de report à la question 3', $this->manager);

        $trace = $grade->rectifications()->sole();
        expect($grade->fresh()->value)->toBe(9.5)
            ->and($trace->old_value)->toBe(8.0)
            ->and($trace->new_value)->toBe(9.5)
            ->and($trace->reason)->toBe('Erreur de report à la question 3')
            ->and($trace->author_id)->toBe($this->manager->id)
            ->and(ActivityLog::where('action', 'grade.rectified')->exists())->toBeTrue();
    });

    it('verrouille de nouveau la note après la rectification', function () {
        $grade = publishedGrade($this->course, 8);
        app(RectifyGrade::class)($grade, 9, 'Barème corrigé', $this->manager);

        expect(fn () => $grade->fresh()->update(['value' => 20]))->toThrow(PublishedGradeIsLocked::class);
    });

    it('répercute la rectification sur la note finale et sur le certificat', function () {
        $exam = evaluation($this->course);
        $this->course->gradingComponents()->create(['kind' => 'evaluation', 'evaluation_id' => $exam->id, 'label' => 'Examen', 'weight' => 100]);
        $grade = publishedGrade($this->course, 12, $exam->id);
        $final = Grade::create(['user_id' => $grade->user_id, 'course_id' => $this->course->id, 'value' => 12, 'status' => GradeStatus::Validated]);
        app(PublishGrades::class)($this->course, null, $this->manager);

        app(RectifyGrade::class)($grade, 8, 'Copie recomptée', $this->manager);

        expect($final->fresh()->value)->toBe(8.0)
            ->and($final->rectifications()->count())->toBe(1)
            ->and(Certificate::sole()->status)->toBe(CertificateStatus::Revoked);
    });
});
