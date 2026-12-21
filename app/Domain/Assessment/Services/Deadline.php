<?php

namespace App\Domain\Assessment\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Calcule l'échéance d'une copie, une fois pour toutes, à l'heure du serveur (C3).
 *
 * C'est le plus tôt entre « début + durée » et « fermeture de la fenêtre », chacune
 * augmentée du temps additionnel d'un candidat aménagé.
 */
final class Deadline
{
    public static function compute(
        CarbonInterface $startedAt,
        ?int $durationMinutes,
        ?CarbonInterface $closesAt,
        int $extraTimePercent = 0,
    ): ?CarbonImmutable {
        $duration = $durationMinutes === null ? null : $durationMinutes * 60;
        $extra = $duration === null ? 0 : (int) round($duration * $extraTimePercent / 100);

        $candidates = array_filter([
            $duration === null ? null : CarbonImmutable::instance($startedAt)->addSeconds($duration + $extra),
            $closesAt === null ? null : CarbonImmutable::instance($closesAt)->addSeconds($extra),
        ]);

        return $candidates === [] ? null : min($candidates);
    }
}
