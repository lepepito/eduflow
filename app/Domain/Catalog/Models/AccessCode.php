<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Code d'accès donnant une inscription, avec quota et date limite (A3).
 *
 * @property int $id
 * @property string $code
 * @property int|null $quota
 * @property int $used_count
 * @property Carbon|null $expires_at
 */
#[Unguarded]
class AccessCode extends Model
{
    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function isUsable(): bool
    {
        return ($this->quota === null || $this->used_count < $this->quota)
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
