<?php

use App\Domain\Catalog\Models\Course;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Notifications\AppNotice;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->course = Course::factory()->published()->create();
    $this->proctor = member($this->course, Role::Proctor);
    $this->actingAs(member($this->course, Role::Manager));
    $this->exam = evaluation($this->course, attributes: ['opens_at' => null, 'closes_at' => null]);
    $this->plan = fn (string $from, string $to, ?int $proctor = null) => [
        'opens_at' => $from,
        'closes_at' => $to,
        'rooms' => [['name' => 'Amphi 1', 'capacity' => 40, 'proctor_id' => $proctor ?? $this->proctor->id]],
    ];
});

it('planifie une épreuve et prévient les inscrits', function () {
    Notification::fake();
    $learner = enrolled($this->course);

    $this->put(route('manage.exams.schedule', $this->exam), ($this->plan)('2027-02-01T09:00:00Z', '2027-02-01T11:00:00Z'))->assertSessionHasNoErrors();

    expect($this->exam->fresh()->opens_at->toIso8601ZuluString())->toBe('2027-02-01T09:00:00Z')
        ->and($this->exam->rooms()->sole()->proctor_id)->toBe($this->proctor->id);
    Notification::assertSentTo($learner, AppNotice::class);
});

it('n\'affecte pas un surveillant à deux épreuves en même temps', function () {
    $this->put(route('manage.exams.schedule', $this->exam), ($this->plan)('2027-02-01T09:00:00Z', '2027-02-01T11:00:00Z'));
    $other = evaluation($this->course, attributes: ['title' => 'Autre', 'opens_at' => null, 'closes_at' => null]);

    $this->put(route('manage.exams.schedule', $other), ($this->plan)('2027-02-01T10:30:00Z', '2027-02-01T12:00:00Z'))->assertSessionHasErrors('rooms');
    $this->put(route('manage.exams.schedule', $other), ($this->plan)('2027-02-01T11:00:00Z', '2027-02-01T12:00:00Z'))->assertSessionHasNoErrors();
});

it('refuse un apprenant comme surveillant', function () {
    $this->put(route('manage.exams.schedule', $this->exam), ($this->plan)('2027-02-01T09:00:00Z', '2027-02-01T11:00:00Z', enrolled($this->course)->id))
        ->assertSessionHasErrors('rooms.0.proctor_id');
});

it('ne déplace plus une épreuve commencée', function () {
    $running = evaluation($this->course);
    startedAttempt($running);

    $this->put(route('manage.exams.schedule', $running), ($this->plan)('2027-02-01T09:00:00Z', '2027-02-01T11:00:00Z'))->assertSessionHasErrors('opens_at');
});
