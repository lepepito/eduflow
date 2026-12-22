<?php

namespace App\Domain\Commerce\Models;

use App\Domain\Catalog\Models\Course;
use App\Domain\Commerce\Enums\OrderStatus;
use App\Models\User;
use App\Support\Tenancy\BelongsToInstitution;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Commande d'un cours, d'un pack ou d'un abonnement.
 *
 * @property int $id
 * @property int $user_id
 * @property string $reference
 * @property string $label
 * @property int $subtotal_cents
 * @property int $discount_cents
 * @property int $total_cents
 * @property OrderStatus $status
 * @property CarbonImmutable|null $paid_at
 */
#[Unguarded]
class Order extends Model
{
    use BelongsToInstitution;

    protected function casts(): array
    {
        return ['status' => OrderStatus::class, 'paid_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /** @return HasOne<Invoice, $this> */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }
}
