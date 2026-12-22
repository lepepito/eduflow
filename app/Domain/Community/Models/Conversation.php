<?php

namespace App\Domain\Community\Models;

use App\Models\User;
use App\Support\Tenancy\BelongsToInstitution;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Conversation privée entre deux personnes d'un même établissement (D5).
 *
 * @property int $id
 * @property int $first_id
 * @property int $second_id
 * @property int $first_read_id
 * @property int $second_read_id
 * @property CarbonImmutable|null $last_message_at
 */
#[Unguarded]
class Conversation extends Model
{
    use BelongsToInstitution;

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public static function between(User $one, User $other): self
    {
        return self::firstOrCreate(
            ['first_id' => min($one->id, $other->id), 'second_id' => max($one->id, $other->id)],
            ['institution_id' => $one->institution_id],
        );
    }

    /** @return BelongsTo<User, $this> */
    public function first(): BelongsTo
    {
        return $this->belongsTo(User::class, 'first_id');
    }

    /** @return BelongsTo<User, $this> */
    public function second(): BelongsTo
    {
        return $this->belongsTo(User::class, 'second_id');
    }

    /** @return HasMany<PrivateMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(PrivateMessage::class);
    }

    /** @return HasOne<PrivateMessage, $this> */
    public function lastMessage(): HasOne
    {
        return $this->hasOne(PrivateMessage::class)->latestOfMany();
    }

    #[Scope]
    protected function of(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q->where('first_id', $user->id)->orWhere('second_id', $user->id));
    }

    /** Conversations où l'autre a écrit depuis la dernière lecture. */
    #[Scope]
    protected function unreadBy(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $w) => $w->where('first_id', $user->id)
                ->whereHas('messages', fn ($m) => $m->whereColumn('user_id', 'conversations.second_id')->whereColumn('private_messages.id', '>', 'conversations.first_read_id')))
            ->orWhere(fn (Builder $w) => $w->where('second_id', $user->id)
                ->whereHas('messages', fn ($m) => $m->whereColumn('user_id', 'conversations.first_id')->whereColumn('private_messages.id', '>', 'conversations.second_read_id'))));
    }

    public function includes(User $user): bool
    {
        return in_array($user->id, [$this->first_id, $this->second_id], true);
    }

    public function otherThan(User $user): User
    {
        return $this->first_id === $user->id ? $this->second : $this->first;
    }

    public function lastReadBy(User $user): int
    {
        return $this->first_id === $user->id ? $this->first_read_id : $this->second_read_id;
    }

    public function markReadBy(User $user): void
    {
        $this->update([
            $this->first_id === $user->id ? 'first_read_id' : 'second_read_id' => (int) $this->messages()->max('id'),
        ]);
    }
}
