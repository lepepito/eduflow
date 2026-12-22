<?php

use App\Domain\Assessment\Actions\SubmitAttempt;
use App\Domain\Assessment\Enums\QuestionType;
use App\Domain\Assessment\Models\Question;
use App\Domain\Catalog\Models\Course;
use App\Domain\Content\Models\Media;
use App\Domain\Identity\Enums\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->freezeSecond();
    $this->course = Course::factory()->published()->create();
});

it('n\'envoie jamais le corrigé au navigateur du candidat', function () {
    $attempt = startedAttempt(evaluation($this->course));
    Question::first()->update(['explanation' => 'Le corrigé secret']);

    $response = $this->actingAs($attempt->user)->get(route('exam.show', $attempt))->assertOk();

    expect($response->getContent())->not->toContain('Le corrigé secret')->not->toContain('solution');
    $response->assertInertia(fn ($page) => $page->component('exam/Player')->has('questions', 5)->has('state.server_now'));
});

it('garde les sujets chiffrés en base', function () {
    $question = Question::factory()->create(['statement' => 'Un énoncé confidentiel']);
    $row = DB::table('questions')->find($question->id);

    expect($row->statement)->not->toContain('confidentiel')
        ->and($row->solution)->not->toContain('choice')
        ->and($question->fresh()->statement)->toBe('Un énoncé confidentiel');
});

it('donne au navigateur la raison d\'un refus', function () {
    $attempt = startedAttempt(evaluation($this->course));
    app(SubmitAttempt::class)($attempt);

    $this->actingAs($attempt->user)->putJson(examLink('save', $attempt), ['answers' => batch($attempt, 1)])
        ->assertConflict()
        ->assertJsonPath('reason', 'closed');
});

it('signe une adresse par copie, valable sans session et pour cette copie seulement', function () {
    $evaluation = evaluation($this->course);
    [$mine, $other] = [startedAttempt($evaluation), startedAttempt($evaluation)];

    $links = $this->actingAs($mine->user)->get(route('exam.show', $mine))->assertOk()->inertiaProps('links');
    auth()->logout();

    $this->putJson($links['save'], ['answers' => batch($mine, 2)])->assertOk()->assertJsonCount(2, 'saved');
    $this->putJson(str_replace("/{$mine->id}/", "/{$other->id}/", $links['save']), ['answers' => []])->assertForbidden();
    $this->postJson($links['submit'])->assertOk();
    expect($mine->fresh()->isOpen())->toBeFalse();
});

it('refuse une réponse démesurée', function () {
    $attempt = startedAttempt(evaluation($this->course));
    $answer = ['question_id' => $attempt->questions->first()->question_id, 'value' => ['text' => str_repeat('a', 200_000)], 'seq' => 1];

    $this->actingAs($attempt->user)->putJson(examLink('save', $attempt), ['answers' => [$answer]])->assertUnprocessable();
});

it('ne montre au correcteur que les fichiers déposés par le candidat', function () {
    Storage::fake('local');
    $bank = Question::factory()->create(['type' => QuestionType::File, 'theme' => 'Dépôt', 'options' => null, 'solution' => null, 'rubric' => [['label' => 'Schéma', 'points' => 5]]])->bank;
    $bank->update(['course_id' => $this->course->id, 'institution_id' => $this->course->institution_id]);
    $evaluation = evaluation($this->course, closed: 0, attributes: ['draw_rules' => [['bank_id' => $bank->id, 'theme' => 'Dépôt', 'difficulty' => null, 'count' => 1]]]);
    $someoneElse = Media::create(['institution_id' => $this->course->institution_id, 'owner_id' => member($this->course)->id, 'kind' => 'submission', 'title' => 'copie-du-voisin.pdf', 'path' => 'submissions/1/x.pdf', 'mime' => 'application/pdf', 'size' => 10]);

    foreach (['le sien' => null, 'celui d\'un autre' => $someoneElse->id] as $case => $mediaId) {
        $attempt = startedAttempt($evaluation);
        $this->actingAs($attempt->user);
        $mediaId ??= $this->postJson(examLink('file', $attempt), ['file' => UploadedFile::fake()->create('schema.pdf', 20, 'application/pdf')])->assertOk()->json('media_id');
        $this->putJson(examLink('save', $attempt), ['answers' => [['question_id' => $attempt->questions->first()->question_id, 'value' => ['media_id' => $mediaId], 'seq' => 1]]])->assertOk();
        app(SubmitAttempt::class)($attempt);

        $this->actingAs($this->course->owner)->get(route('teach.grading.copy', [$evaluation, $attempt->anonymous_code]))
            ->assertInertia(fn ($page) => $page->where('items.0.file_url', fn (?string $url) => ($url !== null) === ($case === 'le sien')));
    }
});

it('suit la salle et agit en direct', function () {
    $evaluation = evaluation($this->course);
    $room = examRoom($evaluation);
    $attempt = startedAttempt($evaluation);
    $deadline = $attempt->deadline_at;

    // Le candidat quitte l'onglet.
    $this->actingAs($attempt->user)->postJson(examLink('incident', $attempt), ['type' => 'tab_hidden'])->assertOk();

    $this->actingAs($room->proctor);
    $this->getJson(route('proctor.rooms.state', $room))
        ->assertJsonPath('attempts.0.name', $attempt->user->name)
        ->assertJsonPath('attempts.0.incidents.0.type', 'tab_hidden');

    $this->postJson(route('proctor.rooms.time', $room), ['minutes' => 5, 'attempt_id' => $attempt->id])->assertOk();
    $this->postJson(route('proctor.rooms.message', $room), ['body' => 'Question 4 : lire « au moins un ».'])->assertOk();

    // Même sans WebSocket, le candidat reçoit le temps et l'annonce avec son prochain enregistrement.
    $this->actingAs($attempt->user)->putJson(examLink('save', $attempt), ['answers' => [], 'last_message_id' => 0])
        ->assertJsonPath('messages.0.body', 'Question 4 : lire « au moins un ».');
    expect($attempt->fresh()->deadline_at->equalTo($deadline->addMinutes(5)))->toBeTrue();
});

it('demande un motif pour ramasser une copie', function () {
    $evaluation = evaluation($this->course);
    $room = examRoom($evaluation);
    $attempt = startedAttempt($evaluation);

    $this->actingAs($room->proctor)->postJson(route('proctor.rooms.submit', $room), ['attempt_id' => $attempt->id])->assertUnprocessable();
    $this->postJson(route('proctor.rooms.submit', $room), ['attempt_id' => $attempt->id, 'reason' => 'Téléphone sur la table'])->assertOk();

    expect($attempt->fresh()->isOpen())->toBeFalse();
    $this->assertDatabaseHas('activity_logs', ['action' => 'exam.submitted_by_proctor']);
});

it('ferme la salle à un surveillant qui n\'y est pas affecté', function () {
    $room = examRoom(evaluation($this->course));

    $this->actingAs(member($this->course, Role::Proctor))->get(route('proctor.rooms.show', $room))->assertForbidden();
    $this->actingAs(member($this->course, Role::Manager))->get(route('proctor.rooms.show', $room))->assertOk();
});
