<?php

namespace App\Domain\Assessment\Events;

use App\Domain\Assessment\Models\Attempt;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/** La copie a été remise par le surveillant ou par la minuterie : l'écran du candidat se ferme. */
final class AttemptClosed implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    public function __construct(private readonly Attempt $attempt) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("attempt.{$this->attempt->id}");
    }

    public function broadcastAs(): string
    {
        return 'closed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['by' => $this->attempt->submitted_by];
    }
}
