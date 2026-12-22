<?php

namespace App\Domain\Live\Actions;

use App\Domain\Live\Models\LiveAttendance;
use App\Domain\Live\Models\LiveSession;
use App\Models\User;

/**
 * Compte le temps passé en classe à partir des signes de vie envoyés par le navigateur (D3).
 * Un silence plus long que la limite n'est pas compté : fermer l'onglet arrête le compteur.
 */
final class RecordAttendance
{
    /** Le navigateur se signale toutes les vingt secondes. */
    private const MAX_GAP_SECONDS = 45;

    public function __invoke(LiveSession $session, User $user, ?bool $consents = null): LiveAttendance
    {
        $attendance = LiveAttendance::firstOrCreate(
            ['live_session_id' => $session->id, 'user_id' => $user->id],
            ['joined_at' => now(), 'last_seen_at' => now()],
        );
        $gap = (int) $attendance->last_seen_at->diffInSeconds(now());

        $attendance->update([
            'seconds' => $attendance->seconds + ($gap <= self::MAX_GAP_SECONDS ? max(0, $gap) : 0),
            'last_seen_at' => now(),
            ...($consents === null ? [] : ['consented_at' => $consents ? now() : null]),
        ]);

        return $attendance;
    }
}
