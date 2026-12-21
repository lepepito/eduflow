<?php

namespace App\Domain\Assessment\Actions;

use App\Domain\Assessment\Enums\AttemptStatus;
use App\Domain\Assessment\Events\AttemptDeadlineChanged;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\ExamRoom;
use App\Domain\Assessment\Models\TimeAdjustment;
use App\Domain\Identity\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Ajoute du temps à un candidat, ou à toute la salle si aucun n'est précisé (C6). */
final class AdjustTime
{
    public function __invoke(ExamRoom $room, User $author, int $seconds, ?Attempt $attempt = null, ?string $reason = null): TimeAdjustment
    {
        [$adjustment, $attempts] = DB::transaction(function () use ($room, $author, $seconds, $attempt, $reason): array {
            $attempts = $room->attempts()
                ->where('status', AttemptStatus::InProgress)
                ->whereNotNull('deadline_at')
                ->when($attempt, fn ($q) => $q->whereKey($attempt->id))
                ->lockForUpdate()
                ->get();

            foreach ($attempts as $target) {
                $target->update(['deadline_at' => $target->deadline_at->addSeconds($seconds)]);
            }

            $adjustment = TimeAdjustment::create([
                'room_id' => $room->id,
                'attempt_id' => $attempt?->id,
                'author_id' => $author->id,
                'seconds' => $seconds,
                'reason' => $reason,
            ]);

            ActivityLog::record('exam.time_added', $room->evaluation, [
                'seconds' => $seconds,
                'candidate' => $attempt?->user->name,
                'reason' => $reason,
            ]);

            return [$adjustment, $attempts];
        });

        $attempts->each(fn (Attempt $target) => AttemptDeadlineChanged::dispatch($target, $seconds));

        return $adjustment;
    }
}
