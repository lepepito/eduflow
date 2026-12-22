<?php

namespace App\Domain\Live\Events;

use App\Domain\Live\Models\LiveSession;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/** La classe s'ouvre, se ferme, se répartit en sous-groupes, ou le droit d'écrire au tableau change. */
final class LiveSessionChanged implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    public function __construct(private readonly LiveSession $session) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel("live.{$this->session->id}");
    }

    public function broadcastAs(): string
    {
        return 'session';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return self::state($this->session);
    }

    /** @return array<string, mixed> */
    public static function state(LiveSession $session): array
    {
        return [
            'state' => $session->state(),
            'breakouts' => (object) ($session->breakouts ?? []),
            'learners_can_draw' => $session->learners_can_draw,
        ];
    }
}
