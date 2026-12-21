<?php

namespace App\Support\Tenancy;

use App\Domain\Identity\Models\Institution;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pour les tables racines, qui portent `institution_id`. */
trait BelongsToInstitution
{
    public static function bootBelongsToInstitution(): void
    {
        static::addGlobalScope(new InstitutionScope);

        static::creating(function ($model): void {
            $model->institution_id ??= InstitutionScope::currentInstitutionId();
        });
    }

    /** @return BelongsTo<Institution, $this> */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }
}
