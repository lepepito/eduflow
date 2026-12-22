<?php

use App\Domain\Catalog\Models\Course;
use App\Domain\Community\Models\ForumThread;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Notifications\AppNotice;
use App\Domain\Learning\Actions\RecordLessonActivity;
use App\Domain\Learning\Services\Scoreboard;
use App\Domain\Live\Models\LiveSession;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->freezeSecond();
    $this->course = Course::factory()->published()->create(['points' => Scoreboard::DEFAULTS]);
    $this->learner = enrolled($this->course);
    $this->finish = fn (int $count, ?User $learner = null) => $this->course->currentVersion->lessons()->limit($count)->get()
        ->each(fn ($lesson) => app(RecordLessonActivity::class)($learner ?? $this->learner, $this->course, $lesson, completed: true));
    $this->score = function (?User $learner = null): int {
        $board = app(Scoreboard::class);

        return $board->total($this->course, $board->counts($learner ?? $this->learner, $this->course));
    };
    $this->settings = fn (array $badges) => ['is_enabled' => true, 'points' => Scoreboard::DEFAULTS, 'badges' => $badges];
    $this->badge = ['title' => 'Premiers pas', 'criterion' => 'lesson', 'threshold' => 2, 'icon' => 'book', 'tone' => 'blue'];
});

it('compte une leçon une seule fois', function () {
    ($this->finish)(2);
    ($this->finish)(2);

    expect(($this->score)())->toBe(20);
});

it('récompense une réponse retenue, pas une réponse à sa propre question', function () {
    $helper = enrolled($this->course);
    $thread = ForumThread::create(['course_id' => $this->course->id, 'user_id' => $this->learner->id, 'title' => 'Une question', 'last_post_at' => now()]);
    $own = $thread->posts()->create(['user_id' => $this->learner->id, 'body' => 'J\'ai trouvé tout seul']);
    $answer = $thread->posts()->create(['user_id' => $helper->id, 'body' => 'Voici comment faire']);
    $this->actingAs($this->learner);

    $this->post(route('forum.solution', [$this->course, $thread, $own]));
    expect(($this->score)())->toBe(0);
    $this->post(route('forum.solution', [$this->course, $thread, $answer]));
    expect(($this->score)($helper))->toBe(20);
    // Retirer la solution retire les points : on ne gagne rien à la changer sans cesse.
    $this->post(route('forum.solution', [$this->course, $thread, $answer]));
    expect(($this->score)($helper))->toBe(0);
});

it('compte une classe en direct suivie en grande partie', function () {
    $attend = fn (int $seconds) => LiveSession::create(['course_id' => $this->course->id, 'host_id' => $this->course->owner_id, 'title' => 'Classe', 'starts_at' => now()->subHours(2), 'duration_min' => 60, 'opened_at' => now()->subHours(2), 'closed_at' => now()->subHour()])
        ->attendances()->create(['user_id' => $this->learner->id, 'joined_at' => now()->subHours(2), 'last_seen_at' => now()->subHour(), 'seconds' => $seconds]);
    $attend(3000);
    $attend(600);

    expect(app(Scoreboard::class)->counts($this->learner, $this->course)['live'])->toBe(1);
});

it('donne un badge au seuil, une seule fois, et prévient l\'apprenant', function () {
    $badge = $this->course->badges()->create($this->badge);
    ($this->finish)(1);
    expect($badge->holders()->count())->toBe(0);

    ($this->finish)(3);

    expect($badge->holders()->pluck('users.id')->all())->toBe([$this->learner->id]);
    Notification::assertSentToTimes($this->learner, AppNotice::class, 1);
});

it('donne aussitôt un nouveau badge à ceux qui le méritent déjà', function () {
    ($this->finish)(2);

    $this->actingAs($this->course->owner)->put(route('teach.courses.rewards', $this->course), ($this->settings)([$this->badge]))->assertSessionHasNoErrors();

    expect($this->course->badges()->sole()->holders()->count())->toBe(1);
});

it('garde les badges acquis quand la règle change, et réserve les réglages à l\'auteur', function () {
    $badge = $this->course->badges()->create($this->badge);
    ($this->finish)(2);
    $this->actingAs($this->course->owner)->put(route('teach.courses.rewards', $this->course), ($this->settings)([[...$this->badge, 'id' => $badge->id, 'threshold' => 50]]));
    expect($badge->fresh()->threshold)->toBe(50)->and($badge->holders()->count())->toBe(1);

    $this->actingAs(member($this->course, Role::Trainer))->put(route('teach.courses.rewards', $this->course), ($this->settings)([]))->assertForbidden();
});

it('ne montre rien dans un cours qui ne donne pas de points', function () {
    $this->course->update(['points' => null]);
    $this->course->badges()->create($this->badge);
    ($this->finish)(3);

    Notification::assertNothingSent();
    $this->actingAs($this->learner)->get(route('learn.courses.show', $this->course))->assertInertia(fn ($page) => $page->where('rewards', null));
});
