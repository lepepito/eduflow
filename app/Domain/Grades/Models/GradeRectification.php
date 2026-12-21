<?php

namespace App\Domain\Grades\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Trace d'une rectification : ancienne valeur, nouvelle valeur, motif, auteur (§6).
 *
 * @property float $old_value
 * @property float $new_value
 * @property string $reason
 */
#[Unguarded]
class GradeRectification extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['old_value' => 'float', 'new_value' => 'float'];
    }

    /** @return BelongsTo<Grade, $this> */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
