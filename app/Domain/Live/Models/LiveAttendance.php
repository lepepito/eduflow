<?php

namespace App\Domain\Live\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Présence d'une personne à une classe (D3).
 *
 * @property int $user_id
 * @property int $seconds
 * @property CarbonImmutable $joined_at
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable|null $consented_at
 */
#[Unguarded]
class LiveAttendance extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['joined_at' => 'datetime', 'last_seen_at' => 'datetime', 'consented_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
