<?php

use App\Domain\Catalog\Models\Course;
use App\Domain\Content\Models\Media;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Notifications\AppNotice;
use App\Domain\Live\Models\LiveAttendance;
use App\Domain\Live\Models\LiveSession;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->freezeSecond();
    $this->course = Course::factory()->published()->create();
    $this->host = $this->course->owner;
    $this->learner = enrolled($this->course);
    $this->session = LiveSession::create(['course_id' => $this->course->id, 'host_id' => $this->host->id, 'title' => 'Révisions', 'starts_at' => now()->addHour(), 'duration_min' => 60]);
    $this->stroke = fn (array $with = []) => ['id' => (string) Str::uuid(), 'shape' => ['type' => 'path', 'color' => 'white', 'size' => 5, 'points' => [0, 0, 100, 100]], ...$with];
});

describe('planification', function () {
    it('planifie une classe et prévient les inscrits', function () {
        Notification::fake();
        $plan = ['title' => 'Les index', 'starts_at' => now()->addDay()->toIso8601String(), 'duration_min' => 45, 'group_id' => null, 'is_recorded' => false];

        $this->actingAs($this->host)->post(route('teach.live.store', $this->course), $plan)->assertSessionHasNoErrors();

        expect(LiveSession::where('title', 'Les index')->sole()->state())->toBe('scheduled');
        Notification::assertSentTo($this->learner, AppNotice::class);
    });

    it('refuse deux classes en même temps pour un même formateur', function () {
        $plan = ['title' => 'Autre', 'starts_at' => now()->addMinutes(90)->toIso8601String(), 'duration_min' => 45, 'group_id' => null, 'is_recorded' => false];

        $this->actingAs($this->host)->post(route('teach.live.store', $this->course), $plan)->assertSessionHasErrors('starts_at');
    });

    it('rappelle la classe un quart d\'heure avant, une seule fois', function () {
        $this->travelTo($this->session->starts_at->subMinutes(10));
        Notification::fake();

        $this->artisan('eduflow:remind-live')->assertSuccessful();
        $this->artisan('eduflow:remind-live')->assertSuccessful();

        Notification::assertSentToTimes($this->learner, AppNotice::class, 1);
    });
});

describe('accès', function () {
    it('n\'admet que les apprenants du groupe convoqué', function () {
        $group = $this->course->groups()->create(['name' => 'B', 'trainer_id' => member($this->course, Role::Trainer)->id]);
        $this->session->update(['group_id' => $group->id]);

        $this->actingAs($this->learner)->get(route('live.show', $this->session))->assertForbidden();
        $this->learner->enrollments()->sole()->update(['group_id' => $group->id]);
        $this->get(route('live.show', $this->session))->assertOk();
    });

    it('réserve l\'ouverture et les réglages au formateur qui anime', function () {
        $this->actingAs($this->learner)->postJson(route('live.open', $this->session))->assertForbidden();
        $this->putJson(route('live.settings', $this->session), ['learners_can_draw' => true])->assertForbidden();
        $this->actingAs($this->host)->postJson(route('live.open', $this->session))->assertJsonPath('state', 'live');
    });

    it('cache la classe d\'un autre établissement', function () {
        $this->actingAs(enrolled(Course::factory()->published()->create()))->get(route('live.show', $this->session))->assertNotFound();
    });
});

describe('présence', function () {
    beforeEach(fn () => $this->session->update(['opened_at' => now()]));

    it('compte le temps de connexion réel, sans les coupures', function () {
        $this->actingAs($this->learner);
        $this->postJson(route('live.presence', $this->session), ['consents' => true]);

        foreach ([20, 20, 600, 20] as $seconds) {
            $this->travel($seconds)->seconds();
            $this->postJson(route('live.presence', $this->session));
        }

        // Dix minutes sans signe de vie : l'onglet était fermé, elles ne comptent pas.
        expect(LiveAttendance::sole())->seconds->toBe(60)->consented_at->not->toBeNull();
    });

    it('dresse la feuille de présence avec les absents', function () {
        enrolled($this->course);
        $this->session->attendances()->create(['user_id' => $this->learner->id, 'joined_at' => now(), 'last_seen_at' => now(), 'seconds' => 2400]);
        $this->travel(60)->minutes();

        $this->actingAs($this->host)->postJson(route('live.close', $this->session))->assertJsonPath('state', 'ended');
        $this->get(route('teach.live.attendance', $this->session))->assertInertia(fn ($page) => $page
            ->where('minutes', 60)
            ->has('rows', 2)
            ->where('rows', fn ($rows) => $rows->pluck('status')->sort()->values()->all() === ['absent', 'present']));
        expect($this->get(route('teach.live.export', $this->session))->streamedContent())->toContain('Présent')->toContain('Absent');
    });
});

describe('tableau et sous-groupes', function () {
    beforeEach(fn () => $this->session->update(['opened_at' => now()]));

    it('ne laisse un apprenant écrire au tableau commun que si le formateur le permet', function () {
        $this->actingAs($this->learner)->postJson(route('live.draw', $this->session), ($this->stroke)())->assertForbidden();
        $this->session->update(['learners_can_draw' => true]);
        $this->postJson(route('live.draw', $this->session), ($this->stroke)())->assertNoContent();
    });

    it('n\'enregistre qu\'une fois un trait envoyé deux fois', function () {
        $stroke = ($this->stroke)();
        $this->actingAs($this->host);
        $this->postJson(route('live.draw', $this->session), $stroke)->assertNoContent();
        $this->postJson(route('live.draw', $this->session), $stroke)->assertNoContent();

        expect($this->session->strokes()->count())->toBe(1);
    });

    it('protège le travail des autres contre l\'effacement', function () {
        $this->session->update(['learners_can_draw' => true]);
        $stroke = ($this->stroke)();
        $this->actingAs($this->host)->postJson(route('live.draw', $this->session), $stroke);

        $this->actingAs($this->learner)->deleteJson(route('live.erase', $this->session), ['ids' => [$stroke['id']]])->assertNoContent();
        $this->deleteJson(route('live.erase', $this->session))->assertForbidden();
        expect($this->session->strokes()->count())->toBe(1);

        $this->actingAs($this->host)->deleteJson(route('live.erase', $this->session))->assertNoContent();
        expect($this->session->strokes()->count())->toBe(0);
    });

    it('garde chaque sous-groupe dans sa salle', function () {
        $other = enrolled($this->course);
        $this->actingAs($this->host)->putJson(route('live.settings', $this->session), ['breakouts' => [$this->learner->id => 1, $other->id => 2]])->assertOk();

        // Il demande la salle 2, mais il est affecté à la salle 1.
        $this->actingAs($this->learner)->postJson(route('live.message', $this->session), ['body' => 'On commence ?', 'room' => 2])->assertJsonPath('room', 1);
        $this->postJson(route('live.draw', $this->session), ($this->stroke)())->assertNoContent();

        $this->actingAs($other)->getJson(route('live.room', $this->session).'?room=1')->assertJsonCount(0, 'messages')->assertJsonCount(0, 'strokes');
        $this->actingAs($this->host)->getJson(route('live.room', $this->session).'?room=1')->assertJsonCount(1, 'messages')->assertJsonCount(1, 'strokes');
    });
});

it('publie l\'enregistrement dans le cours de ceux qui y ont accès', function () {
    $this->session->update(['opened_at' => now()->subHour(), 'closed_at' => now(), 'is_recorded' => true]);
    $media = Media::create(['institution_id' => $this->course->institution_id, 'owner_id' => $this->host->id, 'kind' => 'video', 'title' => 'classe-1', 'path' => 'media/x', 'mime' => 'video/webm', 'size' => 10]);

    $this->actingAs($this->host)->postJson(route('live.recording', $this->session), ['media_id' => $media->id])->assertNoContent();

    $this->actingAs($this->learner)->get(route('learn.courses.show', $this->course))
        ->assertInertia(fn ($page) => $page->has('live', 1)->where('live.0.has_recording', true));
    $this->get(route('live.show', $this->session))->assertInertia(fn ($page) => $page->where('recording', fn (?string $url) => $url !== null));
});
