<?php

use App\Domain\Catalog\Models\Course;
use App\Domain\Community\Events\PrivateMessagePosted;
use App\Domain\Community\Models\Conversation;
use App\Domain\Community\Models\PrivateMessage;
use App\Domain\Community\Services\Contacts;
use App\Domain\Identity\Actions\EraseUser;
use App\Domain\Identity\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->course = Course::factory()->published()->create();
    $this->trainer = $this->course->owner;
    $this->learner = enrolled($this->course);
    $this->write = fn (User $from, User $to, string $body = 'Bonjour') => $this->actingAs($from)->post(route('messages.store'), ['to' => $to->id, 'body' => $body]);
});

it('ouvre une seule conversation par paire, quel que soit celui qui écrit', function () {
    ($this->write)($this->learner, $this->trainer, 'Une question')->assertRedirect();
    ($this->write)($this->trainer, $this->learner, 'Je vous écoute')->assertRedirect();

    expect(Conversation::count())->toBe(1)->and(PrivateMessage::pluck('body')->all())->toBe(['Une question', 'Je vous écoute']);
});

it('limite les destinataires aux personnes de ses cours et aux responsables', function () {
    $classmate = enrolled($this->course);
    $manager = member($this->course, Role::Manager);
    $stranger = member($this->course);
    $elsewhere = Course::factory()->create()->owner;
    $contacts = app(Contacts::class);

    expect($contacts->of($this->learner)->pluck('id')->sort()->values()->all())
        ->toBe(collect([$this->trainer->id, $classmate->id, $manager->id])->sort()->values()->all())
        ->and($contacts->canWrite($manager, $stranger))->toBeTrue()
        ->and($contacts->canWrite($manager, $elsewhere))->toBeFalse();

    ($this->write)($this->learner, $stranger)->assertForbidden();
    ($this->write)($this->learner, $elsewhere)->assertForbidden();
    expect(PrivateMessage::count())->toBe(0);
});

it('ne laisse un formateur écrire qu\'aux apprenants de ses groupes', function () {
    $colleague = member($this->course, Role::Trainer);
    $group = $this->course->groups()->create(['name' => 'Groupe B', 'trainer_id' => $colleague->id]);
    $other = enrolled($this->course);
    $this->course->enrollments()->where('user_id', $other->id)->update(['group_id' => $group->id]);
    $contacts = app(Contacts::class);

    expect($contacts->canWrite($this->trainer, $this->learner))->toBeTrue()
        ->and($contacts->canWrite($this->trainer, $other))->toBeFalse()
        ->and($contacts->canWrite($this->trainer, $colleague))->toBeTrue()
        ->and($contacts->canWrite($colleague, $other))->toBeTrue();
});

it('cache une conversation à toute autre personne, responsable compris', function () {
    ($this->write)($this->learner, $this->trainer);
    $conversation = Conversation::sole();

    foreach ([enrolled($this->course), member($this->course, Role::Manager)] as $curious) {
        $this->actingAs($curious)->get(route('messages.show', $conversation))->assertNotFound();
        $this->postJson(route('messages.reply', $conversation), ['body' => 'Coucou'])->assertNotFound();
        $this->postJson(route('messages.read', $conversation))->assertNotFound();
    }
});

it('compte les conversations non lues jusqu\'à leur ouverture', function () {
    ($this->write)($this->learner, $this->trainer);
    $unread = fn (User $user) => Conversation::unreadBy($user)->count();
    expect($unread($this->trainer))->toBe(1)->and($unread($this->learner))->toBe(0);

    $this->actingAs($this->trainer)->get(route('messages.show', Conversation::sole()))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('mail', 0)->has('open.messages', 1));

    expect($unread($this->trainer))->toBe(0);
});

it('prévient seulement la personne qui reçoit le message', function () {
    ($this->write)($this->learner, $this->trainer);
    Event::fake([PrivateMessagePosted::class]);

    $this->postJson(route('messages.reply', Conversation::sole()), ['body' => 'Encore une chose'])->assertCreated();

    Event::assertDispatched(PrivateMessagePosted::class, fn (PrivateMessagePosted $event) => $event->broadcastOn()->name === "private-user.{$this->trainer->id}");
});

it('chiffre les messages dans la base', function () {
    ($this->write)($this->learner, $this->trainer, 'Un secret');

    expect(DB::table('private_messages')->value('body'))->not->toContain('secret')->and(PrivateMessage::sole()->body)->toBe('Un secret');
});

it('efface les messages d\'un compte supprimé et ferme la conversation', function () {
    ($this->write)($this->learner, $this->trainer);
    ($this->write)($this->trainer, $this->learner, 'Réponse');
    app(EraseUser::class)($this->learner);

    expect(PrivateMessage::pluck('body')->all())->toBe(['Réponse']);
    $this->actingAs($this->trainer)->postJson(route('messages.reply', Conversation::sole()), ['body' => 'Allô ?'])->assertConflict();
});
