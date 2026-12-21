<?php

namespace App\Domain\Assessment\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Annonce faite par le surveillant à sa salle (C6).
 *
 * @property int $id
 * @property string $body
 */
#[Unguarded]
class RoomMessage extends Model
{
    /** @return BelongsTo<ExamRoom, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(ExamRoom::class, 'room_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
