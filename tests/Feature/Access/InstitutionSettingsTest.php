<?php

use App\Domain\Assessment\Actions\ReportIncident;
use App\Domain\Assessment\Enums\IncidentType;
use App\Domain\Catalog\Models\Course;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Services\DisplayFormats;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->course = Course::factory()->published()->create();
    $this->manager = member($this->course, Role::Manager);
    $this->valid = [
        'date_format' => 'iso',
        'grade_scale' => 100,
        'incident_retention_months' => 6,
        'live_retention_months' => 12,
        'notice_retention_months' => 6,
    ];
});

it('applique à tout l\'établissement le format choisi, sans toucher aux notes gardées', function () {
    $grade = publishedGrade($this->course, 14.71);
    $this->actingAs($this->manager)->put(route('manage.settings.update'), $this->valid)->assertSessionHasNoErrors();

    $formats = DisplayFormats::of($this->course->institution->refresh());
    expect($formats->score(14.71))->toBe('73,55')
        ->and($formats->date(now()->setDate(2027, 3, 9)))->toBe('2027-03-09')
        ->and((float) $grade->refresh()->value)->toBe(14.71);

    $this->actingAs($grade->user)->get(route('learn.grades'))
        ->assertInertia(fn ($page) => $page->where('formats', ['date' => 'iso', 'scale' => 100]))
        ->assertSee('14.71');
});

it('ne change rien chez les autres établissements', function () {
    $other = Course::factory()->published()->create();
    $this->actingAs($this->manager)->put(route('manage.settings.update'), $this->valid);

    expect($other->institution->refresh()->setting('grade_scale'))->toBe(20)
        ->and($other->institution->setting('date_format'))->toBe('text');
});

it('réserve les réglages au responsable et refuse une valeur hors limites', function () {
    $this->actingAs(member($this->course, Role::Trainer))->get(route('manage.settings.edit'))->assertForbidden();
    $this->actingAs($this->manager)
        ->put(route('manage.settings.update'), [...$this->valid, 'grade_scale' => 7, 'incident_retention_months' => 1])
        ->assertSessionHasErrors(['grade_scale', 'incident_retention_months']);
});

it('efface les traces d\'examen à la durée choisie, et garde la copie', function () {
    $attempt = startedAttempt(evaluation($this->course));
    app(ReportIncident::class)($attempt, IncidentType::cases()[0]);
    DB::table('attempts')->where('id', $attempt->id)->update(['started_at' => now()->subMonths(7)]);

    $this->artisan('eduflow:purge');
    expect($attempt->incidents()->count())->toBe(1);

    $this->course->institution->update(['settings' => $this->valid]);
    $this->artisan('eduflow:purge');
    expect($attempt->incidents()->count())->toBe(0)->and($attempt->fresh())->not->toBeNull();
});
