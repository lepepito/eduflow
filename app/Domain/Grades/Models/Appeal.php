<?php

namespace App\Domain\Grades\Models;

use App\Domain\Grades\Enums\AppealStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Recours d'un apprenant contre une note publiée (C9).
 *
 * @property AppealStatus $status
 * @property string $message
 * @property string|null $response
 */
#[Unguarded]
class Appeal extends Model
{
    protected function casts(): array
    {
        return ['status' => AppealStatus::class, 'handled_at' => 'datetime'];
    }

    /** @return BelongsTo<Grade, $this> */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
