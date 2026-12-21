<?php

namespace App\Domain\Assessment\Events;

use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\Incident;
use Carbon\CarbonInterface;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fil d'activité d'une salle, reçu en direct par le surveillant.
 *
 * ShouldRescue : si Reverb est arrêté, l'examen continue. Le WebSocket accélère, le HTTP fait foi.
 */
final class ProctorFeed implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    /** @param array<string, mixed> $payload */
    private function __construct(private readonly int $roomId, public readonly string $kind, public readonly array $payload) {}

    public static function progress(Attempt $attempt, CarbonInterface $at): void
    {
        self::send($attempt, 'progress', [
            'answered' => $attempt->answers()->whereNotNull('value')->where('value', '!=', 'null')->count(),
            'last_seen_at' => $at->toIso8601String(),
        ]);
    }

    public static function incident(Attempt $attempt, Incident $incident): void
    {
        self::send($attempt, 'incident', [
            'id' => $incident->id,
            'type' => $incident->type->value,
            'label' => $incident->type->label(),
            'details' => $incident->details,
            'created_at' => $incident->created_at->toIso8601String(),
        ]);
    }

    public static function status(Attempt $attempt): void
    {
        self::send($attempt, 'status', [
            'status' => $attempt->status->value,
            'deadline_at' => $attempt->deadline_at?->toIso8601String(),
        ]);
    }

    /** @param array<string, mixed> $payload */
    private static function send(Attempt $attempt, string $kind, array $payload): void
    {
        if ($attempt->room_id !== null) {
            event(new self($attempt->room_id, $kind, ['attempt_id' => $attempt->id, ...$payload]));
        }
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("proctor.room.{$this->roomId}");
    }

    public function broadcastAs(): string
    {
        return 'feed';
    }
}
