<?php

namespace App\Domain\Commerce\Models;

use App\Support\Tenancy\BelongsToInstitution;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/**
 * Code de réduction (E1).
 *
 * @property string $code
 * @property int $percent_off
 * @property int|null $max_uses
 * @property int $used_count
 * @property CarbonImmutable|null $expires_at
 */
#[Unguarded]
class Coupon extends Model
{
    use BelongsToInstitution;

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function isUsable(): bool
    {
        return ($this->max_uses === null || $this->used_count < $this->max_uses)
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
