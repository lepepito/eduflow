<?php

use App\Domain\Assessment\Actions\AdjustTime;
use App\Domain\Assessment\Actions\CloseExpiredAttempts;
use App\Domain\Assessment\Actions\SaveAnswers;
use App\Domain\Assessment\Actions\StartAttempt;
use App\Domain\Assessment\Actions\SubmitAttempt;
use App\Domain\Assessment\Enums\AttemptStatus;
use App\Domain\Assessment\Enums\IncidentType;
use App\Domain\Assessment\Exceptions\AttemptRefused;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Services\QuestionDrawer;
use App\Domain\Catalog\Models\Course;
use App\Domain\Identity\Models\Accommodation;

beforeEach(function () {
    $this->freezeSecond();
    $this->course = Course::factory()->published()->create();
});

/** Lot de réponses tel que l'envoie le navigateur. */
function batch(Attempt $attempt, int $count, int $seq = 1, string $choice = 'a'): array
{
    return $attempt->questions()->limit($count)->pluck('question_id')
        ->map(fn (int $id) => [
            'question_id' => $id,
            'value' => ['choice' => $choice],
            'seq' => $seq,
            'client_at' => now()->toIso8601String(),
        ])->all();
}

describe('accès', function () {
    it('refuse un candidat hors fenêtre, non inscrit ou sans ses prérequis', function (array $attributes, bool $isEnrolled, string $reason) {
        $evaluation = evaluation($this->course, attributes: $attributes);
        $learner = $isEnrolled ? enrolled($this->course) : member($this->course);

        try {
            startedAttempt($evaluation, $learner);
            $this->fail('La tentative aurait dû être refusée.');
        } catch (AttemptRefused $e) {
            expect($e->reason)->toBe($reason);
        }
    })->with([
        'pas encore ouverte' => [fn () => ['opens_at' => now()->addHour()], true, 'upcoming'],
        'déjà fermée' => [fn () => ['closes_at' => now()->subMinute()], true, 'closed'],
        'non inscrit' => [[], false, 'not_enrolled'],
        'prérequis manquant' => [['access_rule' => ['lesson_completed' => 'inconnue']], true, 'prerequisites'],
    ]);

    it('n\'accorde qu\'une seule tentative à un examen', function () {
        $evaluation = evaluation($this->course);
        $attempt = startedAttempt($evaluation);
        app(SubmitAttempt::class)($attempt);

        expect(fn () => startedAttempt($evaluation, $attempt->user))->toThrow(AttemptRefused::class);
    });

    it('rend la même copie, avec la même échéance, à un candidat qui revient', function () {
        $evaluation = evaluation($this->course);
        $attempt = startedAttempt($evaluation);

        $this->travel(10)->minutes();
        $again = app(StartAttempt::class)($evaluation, $attempt->user);

        expect($again->id)->toBe($attempt->id)
            ->and($again->deadline_at)->toEqual($attempt->deadline_at)
            ->and($evaluation->attempts()->count())->toBe(1);
    });
});

describe('tirage', function () {
    it('fige la copie et permet au jury de rejouer le tirage', function () {
        $attempt = startedAttempt(evaluation($this->course, closed: 8));

        $drawn = $attempt->questions()->get()->map(fn ($q) => [$q->question_id, $q->option_order])->all();
        $replayed = array_map(
            fn ($d) => [$d['question']->id, $d['option_order']],
            app(QuestionDrawer::class)->draw($attempt->evaluation, $attempt->seed),
        );

        expect($replayed)->toBe($drawn);
    });

    it('mélange les questions différemment d\'un candidat à l\'autre', function () {
        $evaluation = evaluation($this->course, closed: 12);
        $orders = collect(range(1, 3))->map(fn () => startedAttempt($evaluation)->questions()->pluck('question_id')->all());

        expect($orders->unique()->count())->toBe(3);
    });
});

describe('minuterie', function () {
    it('donne plus de temps à un candidat aménagé', function () {
        $learner = enrolled($this->course);
        Accommodation::create(['user_id' => $learner->id, 'extra_time_percent' => 50]);

        $attempt = startedAttempt(evaluation($this->course), $learner);

        expect($attempt->remainingSeconds())->toBe(90 * 60);
    });

    it('ajoute du temps à un seul candidat ou à toute la salle', function () {
        $evaluation = evaluation($this->course);
        $room = $evaluation->rooms()->create(['name' => 'Salle A']);
        [$first, $second] = [startedAttempt($evaluation), startedAttempt($evaluation)];

        app(AdjustTime::class)($room, $evaluation->creator, 300, $first);
        expect($first->fresh()->remainingSeconds())->toBe(3900)
            ->and($second->fresh()->remainingSeconds())->toBe(3600);

        app(AdjustTime::class)($room, $evaluation->creator, 60);
        expect($first->fresh()->remainingSeconds())->toBe(3960)
            ->and($second->fresh()->remainingSeconds())->toBe(3660);
    });

    it('remet automatiquement les copies dont le temps est écoulé', function () {
        $attempt = startedAttempt(evaluation($this->course));

        $this->travel(61)->minutes();
        expect(app(CloseExpiredAttempts::class)())->toBe(0);

        $this->travel(2)->minutes();
        expect(app(CloseExpiredAttempts::class)())->toBe(1)
            ->and($attempt->fresh()->status)->not->toBe(AttemptStatus::InProgress)
            ->and($attempt->fresh()->submitted_by)->toBe('timer')
            ->and($attempt->fresh()->submitted_at)->toEqual($attempt->deadline_at);
    });
});

describe('sauvegarde', function () {
    it('absorbe un renvoi et ignore un message en retard', function () {
        $attempt = startedAttempt(evaluation($this->course));
        $save = app(SaveAnswers::class);

        $save($attempt, batch($attempt, 1, seq: 5, choice: 'b'));
        $save($attempt, batch($attempt, 1, seq: 5, choice: 'b'));
        $save($attempt, batch($attempt, 1, seq: 3, choice: 'c'));

        expect($attempt->answers()->count())->toBe(1)
            ->and($attempt->answers()->first()->value)->toBe(['choice' => 'b'])
            ->and($attempt->answers()->first()->seq)->toBe(5);

        $save($attempt, batch($attempt, 1, seq: 6, choice: 'd'));
        expect($attempt->answers()->first()->value)->toBe(['choice' => 'd']);
    });

    it('ignore une question qui n\'est pas dans la copie', function () {
        $attempt = startedAttempt(evaluation($this->course));
        $other = startedAttempt(evaluation($this->course));

        $saved = app(SaveAnswers::class)($attempt, batch($other, 2));

        expect($saved)->toBe([])->and($attempt->answers()->count())->toBe(0);
    });

    it('refuse une réponse après l\'échéance', function () {
        $attempt = startedAttempt(evaluation($this->course));
        $this->travel(60 * 60 + 6)->seconds();

        expect(fn () => app(SaveAnswers::class)($attempt, batch($attempt, 1)))->toThrow(AttemptRefused::class);
    });

    // Recette n°2 : coupure de 90 secondes, reprise exacte, sans temps en plus.
    it('reprend exactement après une coupure de 90 secondes', function () {
        $attempt = startedAttempt(evaluation($this->course));
        $save = app(SaveAnswers::class);
        $save($attempt, batch($attempt, 3));
        $before = $attempt->remainingSeconds();
        $order = $attempt->questions()->pluck('question_id')->all();

        // Pendant la coupure, deux réponses de plus attendent dans la file locale.
        $queued = array_slice(batch($attempt, 5, seq: 2), 3);
        $this->travel(90)->seconds();
        $save($attempt, $queued, offline: true);

        $resumed = app(StartAttempt::class)($attempt->evaluation, $attempt->user);
        expect($resumed->answers()->count())->toBe(5)
            ->and($resumed->questions()->pluck('question_id')->all())->toBe($order)
            ->and($resumed->deadline_at)->toEqual($attempt->deadline_at)
            ->and($resumed->remainingSeconds())->toBe($before - 90);
    });

    it('accepte une file hors ligne arrivée peu après l\'échéance, et prévient le jury', function () {
        $attempt = startedAttempt(evaluation($this->course));
        $this->travel(59)->minutes();
        $inTime = batch($attempt, 1);

        $this->travel(2)->minutes();
        $tooLate = array_slice(batch($attempt, 2, seq: 9), 1);
        app(SaveAnswers::class)($attempt, [...$inTime, ...$tooLate], offline: true);

        expect($attempt->answers()->count())->toBe(1)
            ->and($attempt->incidents()->first()->type)->toBe(IncidentType::LateSync);

        $this->travel(2)->minutes();
        expect(fn () => app(SaveAnswers::class)($attempt, $inTime, offline: true))->toThrow(AttemptRefused::class);
    });
});

it('note une copie de questions fermées sur 20', function () {
    $attempt = startedAttempt(evaluation($this->course, closed: 4));
    $ids = $attempt->questions()->pluck('question_id')->all();
    app(SaveAnswers::class)($attempt, [
        ['question_id' => $ids[0], 'value' => ['choice' => 'a'], 'seq' => 1],
        ['question_id' => $ids[1], 'value' => ['choice' => 'a'], 'seq' => 1],
        ['question_id' => $ids[2], 'value' => ['choice' => 'a'], 'seq' => 1],
        ['question_id' => $ids[3], 'value' => ['choice' => 'b'], 'seq' => 1],
    ]);

    app(SubmitAttempt::class)($attempt);

    expect($attempt->fresh()->score)->toBe(15.0)
        ->and($attempt->fresh()->status)->toBe(AttemptStatus::Graded);
});
