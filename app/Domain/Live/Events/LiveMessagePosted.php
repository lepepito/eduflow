<?php

namespace App\Domain\Live\Events;

use App\Domain\Live\Models\LiveMessage;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/** Un message vient d'être écrit dans la discussion de la classe. */
final class LiveMessagePosted implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    public function __construct(private readonly LiveMessage $message) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel("live.{$this->message->live_session_id}");
    }

    public function broadcastAs(): string
    {
        return 'message';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return self::data($this->message);
    }

    /** @return array<string, mixed> */
    public static function data(LiveMessage $message): array
    {
        return [...$message->only('id', 'room', 'body', 'created_at', 'user_id'), 'author' => $message->user->name];
    }
}
