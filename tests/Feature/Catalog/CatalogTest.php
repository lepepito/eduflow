<?php

use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Catalog\Actions\CancelEnrollment;
use App\Domain\Catalog\Actions\ImportEnrollments;
use App\Domain\Catalog\Actions\PublishVersion;
use App\Domain\Catalog\Actions\RedeemAccessCode;
use App\Domain\Catalog\Actions\StartNewVersion;
use App\Domain\Catalog\Enums\EnrollmentStatus;
use App\Domain\Catalog\Enums\VersionStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Services\PublicationCheck;
use App\Domain\Learning\Actions\RecordLessonActivity;
use App\Domain\Learning\Services\CourseOutline;
use App\Models\User;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => $this->course = Course::factory()->published()->create());

describe('versions', function () {
    it('garde la progression quand une nouvelle version est publiée', function () {
        $learner = enrolled($this->course);
        $lesson = $this->course->currentVersion->lessons()->first();
        app(RecordLessonActivity::class)($learner, $this->course, $lesson, completed: true);
        expect($learner->enrollments()->sole()->progress_percent)->toBe(33);

        $draft = app(StartNewVersion::class)($this->course);
        $draft->modules()->first()->lessons()->create(['title' => 'Nouvelle leçon', 'position' => 4]);
        app(PublishVersion::class)($draft);

        $this->course->refresh();
        $outline = new CourseOutline($this->course, $this->course->currentVersion, $learner);
        expect($this->course->currentVersion->number)->toBe(2)
            ->and($this->course->versions()->where('number', 1)->sole()->status)->toBe(VersionStatus::Archived)
            ->and($outline->modules()[0]['lessons'][0]['completed'])->toBeTrue()
            ->and($learner->enrollments()->sole()->progress_percent)->toBe(25);
    });

    it('refuse de publier des prérequis circulaires', function () {
        $draft = app(StartNewVersion::class)($this->course);
        [$a, $b, $c] = $draft->lessons()->get()->all();
        $a->update(['unlock_rule' => ['lesson_completed' => $c->key]]);
        $b->update(['unlock_rule' => ['lesson_completed' => $a->key]]);
        $c->update(['unlock_rule' => ['any' => [['lesson_completed' => $b->key]]]]);

        expect(app(PublicationCheck::class)->problems($draft->fresh())[0])->toStartWith('Prérequis qui tournent en rond')
            ->and(fn () => app(PublishVersion::class)($draft->fresh()))->toThrow(ValidationException::class);
    });

    it('refuse de publier une règle qui vise un contenu disparu', function () {
        $draft = app(StartNewVersion::class)($this->course);
        $draft->lessons()->first()->update(['unlock_rule' => ['all' => [
            ['lesson_completed' => 'cle-inconnue'],
            ['score_at_least' => ['evaluation' => 999, 'min' => 10]],
        ]]]);

        expect(app(PublicationCheck::class)->problems($draft->fresh()))->toHaveCount(2);
    });

    it('détecte un cycle qui passe par un quiz', function () {
        $quiz = Evaluation::factory()->create(['course_id' => $this->course->id, 'kind' => 'quiz']);
        $draft = app(StartNewVersion::class)($this->course);
        [$a, $b] = $draft->lessons()->get()->all();
        $a->update(['unlock_rule' => ['score_at_least' => ['evaluation' => $quiz->id, 'min' => 10]]]);
        $b->update(['type' => 'quiz', 'evaluation_id' => $quiz->id, 'unlock_rule' => ['lesson_completed' => $a->key]]);

        expect(app(PublicationCheck::class)->problems($draft->fresh())[0])->toStartWith('Prérequis qui tournent en rond');
    });
});

describe('inscriptions', function () {
    it('met en liste d\'attente quand le cours est complet, puis donne la place libérée', function () {
        $this->course->update(['capacity' => 1]);
        $first = enrolled($this->course);
        [$second, $third] = [enrolled($this->course), enrolled($this->course)];

        expect($second->enrollments()->sole()->status)->toBe(EnrollmentStatus::Waitlisted)
            ->and($third->enrollments()->sole()->waitlist_position)->toBe(2);

        app(CancelEnrollment::class)($first->enrollments()->sole());

        expect($second->enrollments()->sole()->status)->toBe(EnrollmentStatus::Active)
            ->and($third->enrollments()->sole()->status)->toBe(EnrollmentStatus::Waitlisted)
            ->and($second->notifications()->count())->toBe(1);
    });

    it('respecte le quota d\'un code d\'accès', function () {
        $this->course->accessCodes()->create(['code' => 'SQL-2027', 'quota' => 1]);

        app(RedeemAccessCode::class)(member($this->course), ' sql-2027 ');

        expect(fn () => app(RedeemAccessCode::class)(member($this->course), 'SQL-2027'))->toThrow(ValidationException::class)
            ->and($this->course->enrollments()->count())->toBe(1);
    });

    it('importe un groupe depuis un CSV Excel', function () {
        $group = $this->course->groups()->create(['name' => 'G1', 'trainer_id' => $this->course->owner_id]);
        $known = User::factory()->create(['institution_id' => $this->course->institution_id, 'email' => 'salma@argane.test']);
        $stranger = User::factory()->create(['email' => 'omar@ailleurs.test']);

        $report = app(ImportEnrollments::class)($this->course, $group, implode("\r\n", [
            "\xEF\xBB\xBFNom;E-mail;Matricule",
            'Salma Bennani;salma@argane.test;A1',
            'Yassine El Idrissi;yassine@argane.test;A2',
            'Sans adresse;pas-un-email;A3',
            'Omar Tazi;omar@ailleurs.test;A4',
        ]));

        expect($report)->toMatchArray(['enrolled' => 2, 'created' => 1])
            ->and($report['errors'])->toHaveCount(2)
            ->and($group->enrollments()->pluck('user_id'))->toContain($known->id)->not->toContain($stranger->id);
    });
});

it('ouvre une leçon dès que ses prérequis composés sont remplis', function () {
    [$a, $b, $c] = $this->course->currentVersion->lessons()->get()->all();
    $locked = $this->course->currentVersion->modules()->first()->lessons()->create([
        'title' => 'Synthèse', 'position' => 4,
        'unlock_rule' => ['all' => [['lesson_completed' => $a->key], ['any' => [['lesson_completed' => $b->key], ['lesson_completed' => $c->key]]]]],
    ]);
    $learner = enrolled($this->course);
    $isOpen = fn () => (new CourseOutline($this->course, $this->course->fresh()->currentVersion, $learner))
        ->isUnlocked($locked->fresh('module'));

    app(RecordLessonActivity::class)($learner, $this->course, $a, completed: true);
    expect($isOpen())->toBeFalse();

    app(RecordLessonActivity::class)($learner, $this->course, $c, completed: true);
    expect($isOpen())->toBeTrue();
});

it('donne un groupe à chaque inscrit, pour que son formateur le voie', function () {
    // Un cours neuf n'a pas encore de groupe quand le premier apprenant s'inscrit depuis le catalogue.
    $course = Course::factory()->published()->create();
    $first = enrolled($course);
    $second = enrolled($course);

    expect($course->groups()->count())->toBe(1)
        ->and($course->enrollments()->visibleTo($course->owner)->pluck('user_id')->all())->toBe([$first->id, $second->id]);
});
