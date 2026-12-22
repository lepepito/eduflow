<?php

namespace App\Domain\Assessment\Events;

use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\Incident;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

// Nommée : l'extension Swoole définit aussi une fonction `defer`.
use function Illuminate\Support\defer;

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
        self::send($attempt, 'progress', fn () => [
            'answered' => $attempt->answers()->whereNotNull('value')->where('value', '!=', 'null')->count(),
            'last_seen_at' => $at->toIso8601String(),
        ]);
    }

    public static function incident(Attempt $attempt, Incident $incident): void
    {
        self::send($attempt, 'incident', fn () => [
            'id' => $incident->id,
            'type' => $incident->type->value,
            'label' => $incident->type->label(),
            'details' => $incident->details,
            'created_at' => $incident->created_at->toIso8601String(),
        ]);
    }

    public static function status(Attempt $attempt): void
    {
        self::send($attempt, 'status', fn () => [
            'status' => $attempt->status->value,
            'deadline_at' => $attempt->deadline_at?->toIso8601String(),
        ]);
    }

    /**
     * La réponse au candidat part d'abord : il n'attend jamais le serveur WebSocket.
     *
     * @param  Closure(): array<string, mixed>  $payload
     */
    private static function send(Attempt $attempt, string $kind, Closure $payload): void
    {
        if ($attempt->room_id === null) {
            return;
        }

        $broadcast = fn () => event(new self($attempt->room_id, $kind, ['attempt_id' => $attempt->id, ...$payload()]));

        app()->runningInConsole() ? $broadcast() : defer($broadcast);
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
