<?php

use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Catalog\Models\Course;
use App\Domain\Identity\Notifications\AppNotice;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    // Un lundi matin, à l'heure du rappel.
    $this->travelTo('2027-03-08 09:00:00');
    $this->course = Course::factory()->published()->create();
    $this->user = enrolled($this->course);
    Notification::fake();
});

it('rappelle une seule fois un cours laissé de côté depuis une semaine, avec la leçon suivante', function () {
    $enrollment = $this->user->enrollments()->sole();
    $enrollment->update(['last_activity_at' => now()->subDays(6)]);
    $this->artisan('eduflow:remind-learners');
    Notification::assertNothingSent();

    $enrollment->update(['last_activity_at' => now()->subDays(8)]);
    $this->artisan('eduflow:remind-learners');
    $this->travel(1)->days();
    $this->artisan('eduflow:remind-learners');

    Notification::assertSentToTimes($this->user, AppNotice::class, 1);
    Notification::assertSentTo($this->user, AppNotice::class, fn (AppNotice $notice) => $notice->params['course'] === $this->course->title
        && str_contains($notice->url, '/lessons/'));

    // Il revient, puis s'arrête de nouveau : un nouveau rappel est légitime.
    $enrollment->refresh()->update(['last_activity_at' => now()]);
    $this->travel(8)->days();
    $this->artisan('eduflow:remind-learners');
    Notification::assertSentToTimes($this->user, AppNotice::class, 2);
});

it('annonce la veille un examen, à l\'heure du pays', function () {
    $exam = fn (string $opensAt) => evaluation($this->course, attributes: ['kind' => EvaluationKind::Exam, 'opens_at' => $opensAt, 'closes_at' => now()->addWeek()]);
    $exam('2027-03-08 14:00:00');
    $tomorrow = $exam('2027-03-09 08:30:00');
    $exam('2027-03-10 08:30:00');

    $this->artisan('eduflow:remind-learners');
    $this->artisan('eduflow:remind-learners');

    Notification::assertSentToTimes($this->user, AppNotice::class, 1);
    Notification::assertSentTo($this->user, AppNotice::class, fn (AppNotice $notice) => $notice->params['title'] === $tomorrow->title);
});
