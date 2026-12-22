<?php

use App\Domain\Catalog\Models\Course;
use App\Domain\Community\Events\ThreadChanged;
use App\Domain\Community\Models\ForumThread;
use App\Domain\Identity\Enums\Role;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->course = Course::factory()->published()->create();
    $this->learner = enrolled($this->course);
    $this->ask = function (string $body = 'Une question'): ForumThread {
        $this->actingAs($this->learner)->post(route('forum.store', $this->course), ['title' => 'Index sur deux colonnes', 'body' => $body])->assertRedirect();

        return ForumThread::sole();
    };
});

it('prévient les personnes mentionnées, puis l\'auteur du fil', function () {
    $trainer = $this->course->owner;
    $thread = ($this->ask)("@{$trainer->name}, une question");
    expect($trainer->notifications()->sole()->data['title'])->toBe(':name vous a mentionné dans le forum');

    $this->actingAs($trainer)->post(route('forum.reply', [$this->course, $thread]), ['body' => 'Voici la réponse']);
    expect($this->learner->notifications()->sole()->data['title'])->toBe(':name a répondu dans le forum');
});

it('signale chaque changement du fil aux pages ouvertes, sans en envoyer le texte', function () {
    $thread = ($this->ask)();
    Event::fake([ThreadChanged::class]);

    $this->actingAs($this->course->owner)->post(route('forum.reply', [$this->course, $thread]), ['body' => 'Voici la réponse']);

    Event::assertDispatched(ThreadChanged::class, fn (ThreadChanged $event) => $event->broadcastOn()->name === "private-forum.{$thread->id}"
        && $event->broadcastWith() === []);
    expect(member($this->course)->can('discuss', $this->course))->toBeFalse();
});

it('laisse l\'auteur du fil et le formateur choisir la solution', function () {
    $thread = ($this->ask)();
    $post = $thread->posts()->sole();

    $this->actingAs(enrolled($this->course))->post(route('forum.solution', [$this->course, $thread, $post]))->assertForbidden();
    $this->actingAs($this->learner)->post(route('forum.solution', [$this->course, $thread, $post]))->assertRedirect();

    expect($thread->fresh()->solution_post_id)->toBe($post->id);
});

it('cache le texte d\'un message modéré, sans le perdre', function () {
    $thread = ($this->ask)('Un propos déplacé');
    $post = $thread->posts()->sole();

    $this->post(route('forum.hide', [$this->course, $thread, $post]))->assertForbidden();
    $this->actingAs($this->course->owner)->post(route('forum.hide', [$this->course, $thread, $post]))->assertRedirect();
    $this->get(route('forum.show', [$this->course, $thread]))->assertInertia(fn ($page) => $page->where('posts.0.body', 'Un propos déplacé'));

    $this->actingAs($this->learner)->get(route('forum.show', [$this->course, $thread]))
        ->assertInertia(fn ($page) => $page->where('posts.0.is_hidden', true)->where('posts.0.body', null));
});

it('reste fermé à ceux qui ne suivent pas le cours', function () {
    $this->actingAs(member($this->course))->get(route('forum.index', $this->course))->assertNotFound();
    $this->actingAs(member($this->course, Role::Trainer))->get(route('forum.index', $this->course))->assertNotFound();
});
