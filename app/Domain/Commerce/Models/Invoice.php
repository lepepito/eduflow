<?php

namespace App\Domain\Commerce\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Facture à numérotation séquentielle.
 *
 * @property string $number
 */
#[Unguarded]
class Invoice extends Model
{
    protected function casts(): array
    {
        return ['issued_at' => 'datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
