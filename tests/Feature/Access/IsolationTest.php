<?php

use App\Domain\Assessment\Models\QuestionBank;
use App\Domain\Catalog\Actions\EnrollLearner;
use App\Domain\Catalog\Models\Course;
use App\Domain\Identity\Enums\Role;

/*
| Cloisonnement (§8) : un établissement ne voit jamais les données d'un autre, et chacun
| ne voit que ce que son rôle demande. Une ressource d'ailleurs « n'existe pas » : 404.
*/

beforeEach(function () {
    $this->course = Course::factory()->published()->create();
    $this->elsewhere = Course::factory()->published()->create();
});

it('cache le cours d\'un autre établissement', function (Role $role, string $route) {
    $user = member($this->course, $role);

    $this->actingAs($user)->get(route($route, $this->elsewhere))->assertNotFound();
})->with([
    'apprenant' => [Role::Learner, 'learn.courses.show'],
    'formateur' => [Role::Trainer, 'teach.content.show'],
    'formateur, liste des apprenants' => [Role::Trainer, 'teach.learners.index'],
    'responsable, jury' => [Role::Manager, 'manage.jury.show'],
    'forum' => [Role::Learner, 'forum.index'],
]);

it('ne montre au responsable que les examens et les notes de son établissement', function () {
    evaluation($this->course, attributes: ['title' => 'Ici']);
    $other = evaluation($this->elsewhere, attributes: ['title' => 'Ailleurs']);
    $grade = publishedGrade($this->elsewhere, 12);
    $manager = member($this->course, Role::Manager);

    $this->actingAs($manager)->get(route('manage.exams.index'))
        ->assertInertia(fn ($page) => $page->has('exams', 1)->where('exams.0.title', 'Ici'));
    $this->put(route('manage.exams.schedule', $other), [])->assertNotFound();
    $this->put(route('manage.jury.rectify', $grade), ['value' => 20, 'reason' => 'Une raison assez longue'])->assertNotFound();
});

it('laisse au formateur ses groupes seulement', function () {
    $trainer = member($this->course, Role::Trainer);
    $his = $this->course->groups()->create(['name' => 'A', 'trainer_id' => $trainer->id]);
    $other = $this->course->groups()->create(['name' => 'B', 'trainer_id' => member($this->course, Role::Trainer)->id]);
    [$inA, $inB] = [member($this->course), member($this->course)];
    app(EnrollLearner::class)($inA, $this->course, group: $his);
    app(EnrollLearner::class)($inB, $this->course, group: $other);

    $this->actingAs($trainer)->get(route('teach.learners.index', $this->course))
        ->assertInertia(fn ($page) => $page->has('learners', 1)->where('learners.0.name', $inA->name));
    // Il enseigne dans ce cours sans en être l'auteur : il ne peut pas en changer le contenu.
    $this->get(route('teach.content.show', $this->course))->assertForbidden();
    $this->delete(route('teach.learners.destroy', [$this->course, $inB->enrollments()->sole()]))->assertNotFound();
});

it('réserve une banque de questions aux formateurs du cours', function () {
    $bank = QuestionBank::factory()->create(['course_id' => $this->course->id]);

    $this->actingAs(member($this->course, Role::Trainer))->get(route('teach.banks.show', $bank))->assertForbidden();
    $this->actingAs($this->course->owner)->get(route('teach.banks.show', $bank))->assertOk();
});

it('ne donne une copie qu\'à son auteur', function () {
    $attempt = startedAttempt(evaluation($this->course));

    $this->actingAs(enrolled($this->course));
    $this->get(route('exam.show', $attempt))->assertNotFound();
    $this->putJson(route('exam.save', $attempt), ['answers' => []])->assertForbidden();
});
