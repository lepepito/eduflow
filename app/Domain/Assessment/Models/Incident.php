<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Assessment\Enums\IncidentType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Incident relevé pendant un examen sécurisé (C5).
 *
 * @property IncidentType $type
 * @property array<string, mixed>|null $details
 * @property CarbonImmutable $created_at
 */
#[Unguarded]
class Incident extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'type' => IncidentType::class,
            'details' => 'array',
            'client_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Attempt, $this> */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(Attempt::class);
    }
}
