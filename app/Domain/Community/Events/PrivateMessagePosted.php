<?php

namespace App\Domain\Community\Events;

use App\Domain\Community\Models\PrivateMessage;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/** Un message privé vient d'arriver : seule la personne qui le reçoit est prévenue. */
final class PrivateMessagePosted implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    public function __construct(private readonly PrivateMessage $message, private readonly int $recipientId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("user.{$this->recipientId}");
    }

    public function broadcastAs(): string
    {
        return 'message';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return $this->message->only('id', 'conversation_id', 'user_id', 'body', 'created_at');
    }
}
