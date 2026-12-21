<?php

namespace App\Domain\Assessment\Actions;

use App\Domain\Assessment\Enums\AttemptStatus;
use App\Domain\Assessment\Events\AttemptClosed;
use App\Domain\Assessment\Events\ProctorFeed;
use App\Domain\Assessment\Jobs\GradeAttempt;
use App\Domain\Assessment\Models\Attempt;
use Illuminate\Support\Facades\DB;

/** Remet une copie, à la demande du candidat, du surveillant, ou parce que le temps est écoulé. */
final class SubmitAttempt
{
    public const BY_CANDIDATE = 'candidate';

    public const BY_TIMER = 'timer';

    public const BY_PROCTOR = 'proctor';

    public function __invoke(Attempt $attempt, string $by = self::BY_CANDIDATE): Attempt
    {
        $closedNow = DB::transaction(function () use ($attempt, $by): bool {
            $fresh = Attempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();

            // Remettre deux fois la même copie est sans effet.
            if (! $fresh->isOpen()) {
                return false;
            }

            $fresh->update([
                'status' => AttemptStatus::Submitted,
                'submitted_at' => $by === self::BY_TIMER ? $fresh->deadline_at : now(),
                'submitted_by' => $by,
            ]);

            return true;
        });

        $attempt->refresh();

        if ($closedNow) {
            if ($by !== self::BY_CANDIDATE) {
                AttemptClosed::dispatch($attempt);
            }

            ProctorFeed::status($attempt);

            // Un quiz donne son résultat tout de suite ; un examen passe par la file d'attente.
            $attempt->evaluation->isExam() ? GradeAttempt::dispatch($attempt) : GradeAttempt::dispatchSync($attempt);
        }

        return $attempt->refresh();
    }
}
