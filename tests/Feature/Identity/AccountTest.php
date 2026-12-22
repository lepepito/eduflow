<?php

use App\Domain\Catalog\Models\Course;
use App\Domain\Grades\Enums\GradeStatus;
use App\Domain\Grades\Models\Grade;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Institution;
use App\Models\User;

function account(Role $role = Role::Learner): User
{
    return User::factory()->role($role)->create(['institution_id' => Institution::factory()]);
}

it('inscrit un nouveau compte comme apprenant de son établissement', function () {
    $institution = Institution::factory()->create();

    $this->post(route('register.store'), [
        'name' => 'Imane Fassi',
        'email' => 'imane@example.test',
        'institution_id' => $institution->id,
        'password' => 'motdepasse',
        'password_confirmation' => 'motdepasse',
        // Un visiteur ne choisit pas son rôle : ce champ est ignoré.
        'role' => 'admin',
    ])->assertRedirect(route('dashboard', absolute: false));

    $user = User::where('email', 'imane@example.test')->sole();
    expect($user->institution_id)->toBe($institution->id)
        ->and($user->getRoleNames()->all())->toBe([Role::Learner->value]);
    $this->assertAuthenticatedAs($user);
});

it('refuse une adresse déjà prise, quelle que soit la casse', function () {
    $taken = account();

    $this->actingAs(account())
        ->patch(route('profile.update'), ['name' => 'Autre', 'email' => strtoupper($taken->email)])
        ->assertSessionHasErrors('email');
});

it('envoie chacun vers son espace et lui ferme les autres', function (Role $role) {
    $user = account($role);
    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route($role->home()));

    foreach (Role::cases() as $other) {
        $this->actingAs($user)->get(route($other->home()))->assertStatus($other === $role ? 200 : 403);
    }
})->with(Role::cases());

it('déconnecte un compte désactivé pendant sa session', function () {
    $user = account();
    $this->actingAs($user)->get(route('learn.dashboard'))->assertOk();

    $user->update(['is_active' => false]);
    $this->get(route('learn.dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('exporte les données personnelles', function () {
    $user = account();

    $response = $this->actingAs($user)->get(route('profile.export'))->assertDownload('mes-donnees-eduflow.json');

    expect(json_decode($response->streamedContent(), true)['profil']['email'])->toBe($user->email);
});

it('efface l\'identité sans perdre les notes publiées', function () {
    $user = account();
    $name = $user->name;
    $grade = Grade::create([
        'user_id' => $user->id,
        'course_id' => Course::factory()->create(['institution_id' => $user->institution_id])->id,
        'value' => 14,
        'status' => GradeStatus::Published,
        'published_at' => now(),
    ]);

    $this->actingAs($user)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect('/');

    $this->assertGuest();
    expect($user->refresh())
        ->name->not->toBe($name)
        ->email->toEndWith('@eduflow.invalid')
        ->is_active->toBeFalse()
        ->and($grade->refresh()->user_id)->toBe($user->id);
});

it('garde le menu et la langue sur une page introuvable', function (string $url) {
    $user = account();
    $user->update(['locale' => 'ar']);

    $this->actingAs($user)->get($url)->assertNotFound()->assertInertia(fn ($page) => $page
        ->component('public/Error')
        ->where('status', 404)
        ->where('locale', 'ar')
        ->where('auth.user.id', $user->id));
})->with(['/une-page-inconnue', '/catalog/un-cours-inconnu']);
