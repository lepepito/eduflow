<?php

use App\Domain\Assessment\Actions\SaveAnswers;
use App\Domain\Assessment\Actions\SubmitAttempt;
use App\Domain\Catalog\Models\Course;
use App\Domain\Grades\Enums\GradeStatus;
use App\Domain\Grades\Models\Grade;
use App\Domain\Identity\Enums\Role;

beforeEach(function () {
    $this->course = Course::factory()->published()->create();
    $this->manager = member($this->course, Role::Manager);
});

it('mène une note du brouillon à la publication, puis au recours accepté', function () {
    $evaluation = evaluation($this->course);
    $attempt = startedAttempt($evaluation);
    app(SaveAnswers::class)($attempt->id, batch($attempt, 3));
    app(SubmitAttempt::class)($attempt);
    $learner = $attempt->user;

    // Tant que le jury n'a pas publié, l'apprenant ne voit rien.
    $this->actingAs($learner)->get(route('learn.grades'))->assertInertia(fn ($page) => $page->missing('courses.0.grades.0'));

    $this->actingAs($this->manager);
    $this->post(route('manage.jury.publish', [$this->course, $evaluation]));
    expect(Grade::sole()->status)->toBe(GradeStatus::Draft);
    $this->post(route('manage.jury.validate', [$this->course, $evaluation]));
    $this->post(route('manage.jury.publish', [$this->course, $evaluation]));
    expect(Grade::sole())->status->toBe(GradeStatus::Published)->value->toBe(12.0);

    $grade = Grade::sole();
    $this->actingAs($learner)->post(route('learn.grades.appeal', $grade), ['message' => 'La question 4 a deux bonnes réponses possibles.'])->assertSessionHasNoErrors();
    // Un seul recours à la fois.
    $this->post(route('learn.grades.appeal', $grade), ['message' => 'La question 4 a deux bonnes réponses possibles.'])->assertSessionHasErrors('message');

    $appeal = $grade->appeals()->sole();
    $this->actingAs($this->manager)->put(route('manage.appeals.update', $appeal), ['decision' => 'accepted', 'value' => 16, 'response' => 'Exact, la réponse B est comptée.'])->assertSessionHasNoErrors();

    $trace = $grade->rectifications()->sole();
    expect($grade->fresh()->value)->toBe(16.0)
        ->and([(float) $trace->old_value, (float) $trace->new_value, $trace->author_id])->toBe([12.0, 16.0, $this->manager->id])
        ->and($learner->notifications()->count())->toBeGreaterThanOrEqual(2);
});

it('exige un motif pour rectifier, et refuse une note qui n\'est pas publiée', function () {
    $published = publishedGrade($this->course, 9);
    $draft = Grade::create(['user_id' => enrolled($this->course)->id, 'course_id' => $this->course->id, 'value' => 9, 'status' => GradeStatus::Draft]);
    $this->actingAs($this->manager);

    $this->put(route('manage.jury.rectify', $published), ['value' => 11, 'reason' => 'court'])->assertSessionHasErrors('reason');
    $this->put(route('manage.jury.rectify', $draft), ['value' => 11, 'reason' => 'Un motif assez long'])->assertConflict();
    $this->put(route('manage.jury.rectify', $published), ['value' => 11, 'reason' => 'Une réponse juste oubliée'])->assertSessionHasNoErrors();

    expect($published->fresh()->value)->toBe(11.0);
});

it('édite un procès-verbal lisible par Excel', function () {
    $evaluation = evaluation($this->course);
    publishedGrade($this->course, 12.5, $evaluation->id);

    $csv = $this->actingAs($this->manager)->get(route('manage.jury.export', [$this->course, $evaluation]))->assertDownload()->streamedContent();

    expect($csv)->toStartWith("\xEF\xBB\xBFMatricule;Nom;\"Note sur 20\";État")->toContain(';12,5;Publiée');
});

it('ne laisse pas un formateur publier ou rectifier', function () {
    $grade = publishedGrade($this->course, 12);

    $this->actingAs($this->course->owner)->post(route('manage.jury.publish', $this->course))->assertForbidden();
    $this->put(route('manage.jury.rectify', $grade), ['value' => 20, 'reason' => 'Un motif assez long'])->assertForbidden();
});
