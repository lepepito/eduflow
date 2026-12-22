<?php

namespace App\Domain\Live\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Message écrit pendant une classe.
 *
 * @property int $id
 * @property int $live_session_id
 * @property int $room
 * @property string $body
 */
#[Unguarded]
class LiveMessage extends Model
{
    public const UPDATED_AT = null;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
