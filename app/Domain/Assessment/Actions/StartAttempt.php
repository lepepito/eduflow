<?php

namespace App\Domain\Assessment\Actions;

use App\Domain\Assessment\Enums\AttemptStatus;
use App\Domain\Assessment\Events\ProctorFeed;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Assessment\Models\ExamRoom;
use App\Domain\Assessment\Services\Deadline;
use App\Domain\Assessment\Services\ExamGate;
use App\Domain\Assessment\Services\QuestionDrawer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Démarre une copie, ou rend celle déjà commencée : après une coupure, le candidat
 * retrouve son état exact et sa minuterie n'est jamais réinitialisée (§6).
 */
final class StartAttempt
{
    public function __construct(
        private readonly ExamGate $gate,
        private readonly QuestionDrawer $drawer,
    ) {}

    /** @param int|null $seed imposée par les données de démonstration, pour obtenir le même sujet à chaque remise à zéro */
    public function __invoke(Evaluation $evaluation, User $user, ?int $seed = null): Attempt
    {
        $attempt = DB::transaction(function () use ($evaluation, $user, $seed): Attempt {
            // Verrou sur le candidat : un double clic ne crée pas deux copies.
            User::whereKey($user->id)->lockForUpdate()->first();

            $running = $evaluation->attempts()
                ->where('user_id', $user->id)
                ->where('status', AttemptStatus::InProgress)
                ->first();

            if ($running !== null) {
                return $running;
            }

            if ($refusal = $this->gate->refusal($evaluation, $user)) {
                throw $refusal;
            }

            $startedAt = now();
            [$room, $seat] = $this->assignSeat($evaluation);

            $attempt = $evaluation->attempts()->create([
                'user_id' => $user->id,
                'room_id' => $room?->id,
                'seat' => $seat,
                'number' => $evaluation->attempts()->where('user_id', $user->id)->count() + 1,
                'anonymous_code' => $this->anonymousCode($evaluation),
                'seed' => $seed ?? random_int(1, 2_147_483_647),
                'status' => AttemptStatus::InProgress,
                'started_at' => $startedAt,
                'deadline_at' => Deadline::compute(
                    $startedAt,
                    $evaluation->duration_min,
                    $evaluation->closes_at,
                    $user->extraTimePercent(),
                ),
                'last_seen_at' => $startedAt,
            ]);

            $this->freezeCopy($attempt, $evaluation);

            return $attempt;
        });

        // Le surveillant voit la place s'occuper.
        if ($attempt->wasRecentlyCreated) {
            ProctorFeed::status($attempt);
        }

        return $attempt;
    }

    /** Les questions tirées et leur ordre sont figés : modifier la banque pendant l'examen ne change rien. */
    private function freezeCopy(Attempt $attempt, Evaluation $evaluation): void
    {
        $rows = [];

        foreach ($this->drawer->draw($evaluation, $attempt->seed) as $position => $draw) {
            $rows[] = [
                'attempt_id' => $attempt->id,
                'question_id' => $draw['question']->id,
                'position' => $position + 1,
                'points' => $draw['question']->points,
                'option_order' => $draw['option_order'] === null ? null : json_encode($draw['option_order']),
            ];
        }

        $attempt->questions()->insert($rows);
    }

    /** @return array{0: ExamRoom|null, 1: int|null} */
    private function assignSeat(Evaluation $evaluation): array
    {
        $room = $evaluation->rooms()->lockForUpdate()->withCount('attempts')->get()->sortBy('attempts_count')->first();

        return [$room, $room === null ? null : (int) Attempt::where('room_id', $room->id)->max('seat') + 1];
    }

    private function anonymousCode(Evaluation $evaluation): string
    {
        do {
            // Sans 0/O ni 1/I : le code se lit et se dicte sans erreur.
            $code = Str::of(Str::random(40))->upper()->replaceMatches('/[^A-HJ-NP-Z2-9]/', '')->substr(0, 6)->toString();
        } while (strlen($code) < 6 || $evaluation->attempts()->where('anonymous_code', $code)->exists());

        return $code;
    }
}
