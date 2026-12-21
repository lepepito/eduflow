<?php

namespace App\Domain\Commerce\Models;

use App\Domain\Catalog\Models\Course;
use App\Domain\Commerce\Enums\OfferKind;
use App\Support\Tenancy\BelongsToInstitution;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Pack de cours ou abonnement (E1).
 *
 * @property int $id
 * @property OfferKind $kind
 * @property string $title
 * @property int $price_cents
 * @property string|null $interval
 */
#[Unguarded]
class Offer extends Model
{
    use BelongsToInstitution;

    protected function casts(): array
    {
        return ['kind' => OfferKind::class, 'is_active' => 'boolean'];
    }

    /** @return BelongsToMany<Course, $this> */
    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class);
    }
}
