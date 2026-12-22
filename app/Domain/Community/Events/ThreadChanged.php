<?php

namespace App\Domain\Community\Events;

use App\Domain\Community\Models\ForumThread;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un fil du forum vient de changer (§9). Seul le signal est envoyé : chaque page relit ensuite le fil,
 * et n'obtient que ce que son lecteur a le droit de voir.
 */
final class ThreadChanged implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    public function __construct(private readonly ForumThread $thread) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("forum.{$this->thread->id}");
    }

    public function broadcastAs(): string
    {
        return 'changed';
    }

    /** @return array{} */
    public function broadcastWith(): array
    {
        return [];
    }
}
