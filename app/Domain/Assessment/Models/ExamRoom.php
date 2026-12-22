<?php

namespace App\Domain\Assessment\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Salle d'examen, suivie par un surveillant (C6).
 *
 * @property int $id
 * @property int $evaluation_id
 * @property int|null $proctor_id
 * @property string $name
 * @property int $capacity
 * @property int $seated
 */
#[Unguarded]
class ExamRoom extends Model
{
    /** @return BelongsTo<Evaluation, $this> */
    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function proctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proctor_id');
    }

    /** @return HasMany<Attempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(Attempt::class, 'room_id');
    }

    /** @return HasMany<RoomMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(RoomMessage::class, 'room_id')->latest();
    }
}
