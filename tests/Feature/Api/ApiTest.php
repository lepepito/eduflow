<?php

use App\Domain\Assessment\Models\Answer;
use App\Domain\Catalog\Models\Course;
use App\Domain\Certification\Models\Certificate;
use App\Domain\Identity\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

beforeEach(function () {
    $this->course = Course::factory()->published()->create(['title' => 'Bases de données', 'price_cents' => 0]);
    $this->learner = enrolled($this->course);
    /** Un appel avec le jeton d'une personne, comme le ferait une autre application. */
    $this->as = function (User $user, array $abilities = ['access']) {
        // Chaque requête doit s'identifier par son jeton, pas par la mémoire du test précédent.
        Auth::forgetGuards();

        return $this->withToken($user->createToken('test', $abilities)->plainTextToken);
    };
});

describe('jetons', function () {
    it('donne un jeton d\'une heure et le renouvelle une seule fois', function () {
        $login = $this->postJson(route('api.auth.token'), ['email' => $this->learner->email, 'password' => 'password', 'device' => 'Téléphone'])
            ->assertCreated()->assertJsonPath('data.expires_in', 3600)->json('data');
        $this->withToken($login['access_token'])->getJson(route('api.me'))->assertOk()->assertJsonPath('data.email', $this->learner->email);

        Auth::forgetGuards();
        $renewed = $this->withToken($login['refresh_token'])->postJson(route('api.auth.refresh'))->assertOk()->json('data');
        Auth::forgetGuards();
        $this->withToken($login['refresh_token'])->postJson(route('api.auth.refresh'))->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($login['access_token'])->getJson(route('api.me'))->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($renewed['access_token'])->getJson(route('api.me'))->assertOk();

        $this->travel(61)->minutes();
        Auth::forgetGuards();
        $this->withToken($renewed['access_token'])->getJson(route('api.me'))->assertUnauthorized();
    });

    it('ne laisse pas un jeton de renouvellement lire des données, ni l\'inverse', function () {
        ($this->as)($this->learner, ['refresh'])->getJson(route('api.me'))->assertForbidden();
        ($this->as)($this->learner)->postJson(route('api.auth.refresh'))->assertForbidden();
    });

    it('donne la même réponse pour une adresse inconnue et un mauvais mot de passe', function () {
        $try = fn (string $email) => $this->postJson(route('api.auth.token'), ['email' => $email, 'password' => 'faux', 'device' => 'x'])->assertUnauthorized()->json();

        expect($try($this->learner->email))->toBe($try('personne@eduflow.test'));
    });

    it('coupe l\'accès d\'un compte désactivé', function () {
        $client = ($this->as)($this->learner);
        $this->learner->update(['is_active' => false]);

        $client->getJson(route('api.me'))->assertUnauthorized();
    });

    it('demande le second facteur quand il est activé', function () {
        $this->learner->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()])->save();

        $this->postJson(route('api.auth.token'), ['email' => $this->learner->email, 'password' => 'password', 'device' => 'x'])
            ->assertUnauthorized()->assertJsonPath('reason', 'two_factor_required');
    });

    it('n\'accepte pas la session du site', function () {
        $this->actingAs($this->learner)->getJson(route('api.me'))->assertUnauthorized();
    });
});

it('décrit toutes ses erreurs de la même façon', function () {
    $shape = ['type', 'title', 'status', 'reason'];
    $this->get('/api/v1/courses/inconnu')->assertNotFound()->assertHeader('Content-Type', 'application/problem+json')->assertJsonStructure($shape);
    $this->get('/api/v1/inconnu')->assertNotFound()->assertJsonStructure($shape);
    $this->post('/api/v1/courses')->assertMethodNotAllowed()->assertJsonPath('reason', 'method_not_allowed');
    $this->get('/api/v1/me')->assertUnauthorized()->assertJsonPath('reason', 'unauthenticated');
    $this->postJson(route('api.auth.token'))->assertUnprocessable()->assertJsonStructure([...$shape, 'errors' => ['email', 'password', 'device']]);
    ($this->as)($this->course->owner)->getJson(route('api.enrollments.index'))->assertForbidden()->assertJsonPath('reason', 'forbidden');
});

it('filtre, trie et pagine le catalogue', function () {
    Course::factory()->published()->create(['title' => 'Algorithmique', 'subject' => 'Informatique', 'price_cents' => 0]);
    Course::factory()->published()->create(['title' => 'Compilation', 'subject' => 'Informatique', 'price_cents' => 9900]);
    $titles = fn (array $query) => $this->getJson(route('api.courses.index', $query))->assertOk()->json('data.*.title');

    expect($titles([]))->toBe(['Algorithmique', 'Bases de données', 'Compilation'])
        ->and($titles(['sort' => '-title']))->toBe(['Compilation', 'Bases de données', 'Algorithmique'])
        ->and($titles(['filter' => ['price' => 'free'], 'sort' => 'title']))->toBe(['Algorithmique', 'Bases de données'])
        ->and($titles(['filter' => ['subject' => 'Informatique'], 'search' => 'comp']))->toBe(['Compilation']);
    $this->getJson(route('api.courses.index', ['per_page' => 2, 'page' => 2]))->assertJsonPath('meta.total', 3)->assertJsonCount(1, 'data');
    $this->getJson(route('api.courses.index', ['sort' => 'secret']))->assertUnprocessable();
});

it('inscrit à un cours gratuit et renvoie vers le site pour un cours payant', function () {
    $newcomer = member($this->course);
    ($this->as)($newcomer)->postJson(route('api.enrollments.store', $this->course))->assertCreated()->assertJsonPath('data.status', 'active');

    $this->course->update(['price_cents' => 5000]);
    ($this->as)(member($this->course))->postJson(route('api.enrollments.store', $this->course))->assertStatus(402)->assertJsonPath('reason', 'payment_required');
});

it('fait passer une épreuve entière, sans jamais envoyer le corrigé', function () {
    $evaluation = evaluation($this->course, closed: 3, attributes: ['kind' => 'quiz']);
    $client = ($this->as)($this->learner);

    $start = $client->postJson(route('api.attempts.store', $evaluation))->assertCreated();
    expect($start->json('data.questions'))->toHaveCount(3)->and($start->getContent())->not->toContain('solution');
    $id = $start->json('data.id');
    $client->postJson(route('api.attempts.store', $evaluation))->assertOk()->assertJsonPath('data.id', $id);

    $answers = array_map(fn (array $q) => ['question_id' => $q['id'], 'value' => ['choice' => 'a'], 'seq' => 1], $start->json('data.questions'));
    $client->putJson(route('api.attempts.answers', $id), ['answers' => $answers])->assertOk()->assertJsonCount(3, 'data.saved');
    expect(Answer::count())->toBe(3);
    $client->postJson(route('api.attempts.submit', $id))->assertOk()->assertJsonPath('data.status', 'graded');
    $client->putJson(route('api.attempts.answers', $id), ['answers' => $answers])->assertConflict()->assertJsonPath('reason', 'closed');

    ($this->as)(enrolled($this->course))->getJson(route('api.attempts.show', $id))->assertNotFound();
});

it('garde les verrous des leçons', function () {
    [$first, $second] = $this->course->currentVersion->lessons()->get()->all();
    $second->update(['unlock_rule' => ['lesson_completed' => $first->key]]);
    $client = ($this->as)($this->learner);

    $client->getJson(route('api.lessons.show', [$this->course, $second->key]))->assertConflict();
    $client->postJson(route('api.lessons.activity', [$this->course, $first->key]), ['seconds' => 30, 'completed' => true])->assertOk()->assertJsonPath('data.completed', true);
    Auth::forgetGuards();
    $client->getJson(route('api.lessons.show', [$this->course, $second->key]))->assertOk()->assertJsonPath('data.title', $second->title);
});

it('ne montre à chacun que ses notes, et à un formateur que ses groupes', function () {
    $grade = publishedGrade($this->course, 14.5);
    publishedGrade($this->course, 9);
    ($this->as)($grade->user)->getJson(route('api.grades.index'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.value', 14.5);

    $colleague = member($this->course, Role::Trainer);
    $group = $this->course->groups()->create(['name' => 'Groupe B', 'trainer_id' => $colleague->id]);
    $this->course->enrollments()->where('user_id', $this->learner->id)->update(['group_id' => $group->id]);
    ($this->as)($colleague)->getJson(route('api.courses.learners', $this->course))->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.learner.id', $this->learner->id);
    ($this->as)($this->course->owner)->getJson(route('api.courses.learners', [$this->course, 'sort' => '-name']))->assertJsonPath('meta.total', 2);
    ($this->as)(member($this->course, Role::Trainer))->getJson(route('api.courses.learners', $this->course))->assertForbidden();
});

it('vérifie un certificat sans compte, sans dire si un jeton existe', function () {
    $this->getJson(route('api.certificates.verify', 'inconnu'))->assertOk()->assertExactJson(['data' => ['verdict' => 'invalid']]);
    expect(Certificate::count())->toBe(0);
});
