<?php

use App\Domain\Catalog\Models\Course;
use App\Domain\Community\Models\Announcement;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Notifications\AppNotice;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    Notification::fake();
    $this->course = Course::factory()->published()->create();
    $this->colleague = member($this->course, Role::Trainer);
    $this->group = $this->course->groups()->create(['name' => 'Groupe B', 'trainer_id' => $this->colleague->id]);
    $this->inGroup = enrolled($this->course);
    $this->course->enrollments()->where('user_id', $this->inGroup->id)->update(['group_id' => $this->group->id]);
    $this->outside = enrolled($this->course);
    $this->course->enrollments()->where('user_id', $this->outside->id)->update(['group_id' => $this->course->groups()->create(['name' => 'Groupe A', 'trainer_id' => $this->course->owner_id])->id]);
    $this->announce = fn (?int $group) => $this->post(route('teach.announcements.store', $this->course), ['title' => 'Salle changée', 'body' => 'Rendez-vous en B12.', 'group_id' => $group]);
});

it('ne prévient que le groupe visé', function () {
    $this->actingAs($this->colleague);
    ($this->announce)($this->group->id)->assertRedirect();

    Notification::assertSentTo($this->inGroup, AppNotice::class);
    Notification::assertNotSentTo($this->outside, AppNotice::class);
    $this->actingAs($this->inGroup)->get(route('learn.dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->has('announcements', 1));
    $this->actingAs($this->outside)->get(route('learn.dashboard'))->assertInertia(fn (AssertableInertia $page) => $page->has('announcements', 0));
});

it('réserve l\'annonce à tout le cours à son auteur, et un groupe à son formateur', function () {
    $this->actingAs($this->colleague);
    ($this->announce)(null)->assertForbidden();

    $this->actingAs($this->course->owner);
    ($this->announce)($this->group->id)->assertNotFound();
    ($this->announce)(null)->assertRedirect();

    Notification::assertSentTo([$this->inGroup, $this->outside], AppNotice::class);
});

it('laisse seulement son auteur retirer une annonce', function () {
    $this->actingAs($this->course->owner);
    ($this->announce)(null);
    $announcement = Announcement::sole();

    $this->actingAs($this->colleague)->delete(route('teach.announcements.destroy', [$this->course, $announcement]))->assertNotFound();
    $this->actingAs($this->course->owner)->delete(route('teach.announcements.destroy', [$this->course, $announcement]))->assertRedirect();

    expect(Announcement::count())->toBe(0);
});
