<?php

namespace App\Domain\Live\Services;

use App\Domain\Live\Models\LiveAttendance;
use App\Domain\Live\Models\LiveSession;
use App\Models\User;
use Illuminate\Support\Collection;

/** Feuille de présence : chaque apprenant attendu, avec son temps de connexion réel (D3). */
final class AttendanceSheet
{
    /** Part de la classe à suivre pour être compté présent. */
    public const PRESENT_FROM = 0.6;

    /** @return Collection<int, array<string, mixed>> */
    public function rows(LiveSession $session): Collection
    {
        $attendances = $session->attendances()->get()->keyBy('user_id');
        $length = $this->length($session);

        return $session->expected()->orderBy('name')->get(['id', 'name', 'registration_number'])
            ->map(function (User $learner) use ($attendances, $length): array {
                $attendance = $attendances->get($learner->id);
                $share = $attendance === null || $length === 0 ? 0.0 : min(1.0, $attendance->seconds / $length);

                return [
                    ...$learner->only('id', 'name', 'registration_number'),
                    'joined_at' => $attendance?->joined_at,
                    'last_seen_at' => $attendance?->last_seen_at,
                    'minutes' => (int) round(($attendance->seconds ?? 0) / 60),
                    'percent' => (int) round($share * 100),
                    'status' => $this->status($attendance, $share),
                ];
            });
    }

    /** Durée réelle de la classe en secondes : de l'ouverture à la fermeture, ou jusqu'à maintenant. */
    public function length(LiveSession $session): int
    {
        return $session->opened_at === null ? 0 : (int) $session->opened_at->diffInSeconds($session->closed_at ?? now());
    }

    private function status(?LiveAttendance $attendance, float $share): string
    {
        return match (true) {
            $attendance === null => 'absent',
            $share >= self::PRESENT_FROM => 'present',
            default => 'partial',
        };
    }
}
