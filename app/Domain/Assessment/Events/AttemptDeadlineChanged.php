<?php

namespace App\Domain\Assessment\Events;

use App\Domain\Assessment\Models\Attempt;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/** Du temps vient d'être ajouté : la minuterie du candidat et l'écran du surveillant se mettent à jour. */
final class AttemptDeadlineChanged implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    public function __construct(private readonly Attempt $attempt, public readonly int $added) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        $candidate = new PrivateChannel("attempt.{$this->attempt->id}");

        return $this->attempt->room_id === null
            ? [$candidate]
            : [$candidate, new PrivateChannel("proctor.room.{$this->attempt->room_id}")];
    }

    public function broadcastAs(): string
    {
        return 'deadline';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'attempt_id' => $this->attempt->id,
            'deadline_at' => $this->attempt->deadline_at?->toIso8601String(),
            'server_now' => now()->toIso8601String(),
            'added' => $this->added,
        ];
    }
}
