<?php

namespace App\Domain\Assessment\Actions;

use App\Domain\Assessment\Enums\IncidentType;
use App\Domain\Assessment\Events\ProctorFeed;
use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\Incident;
use Carbon\CarbonImmutable;

/** Journalise un incident à l'heure du serveur et prévient le surveillant (C5, C6). */
final class ReportIncident
{
    /** @param array<string, mixed> $details */
    public function __invoke(
        Attempt $attempt,
        IncidentType $type,
        array $details = [],
        ?CarbonImmutable $clientAt = null,
    ): Incident {
        $incident = Incident::create([
            'attempt_id' => $attempt->id,
            'type' => $type,
            'details' => $details ?: null,
            'client_at' => $clientAt,
            'created_at' => CarbonImmutable::now(),
        ]);

        ProctorFeed::incident($attempt, $incident);

        return $incident;
    }
}
