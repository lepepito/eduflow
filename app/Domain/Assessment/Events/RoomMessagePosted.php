<?php

namespace App\Domain\Assessment\Events;

use App\Domain\Assessment\Models\RoomMessage;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/** Annonce du surveillant, affichée sur la copie de tous les candidats de la salle. */
final class RoomMessagePosted implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    public function __construct(private readonly RoomMessage $message) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("exam-room.{$this->message->room_id}");
    }

    public function broadcastAs(): string
    {
        return 'message';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->message->id,
            'body' => $this->message->body,
            'created_at' => $this->message->created_at?->toIso8601String(),
        ];
    }
}
