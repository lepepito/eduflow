<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Assessment\Enums\AttemptStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * La copie d'un candidat. `deadline_at` est fixée par le serveur au démarrage :
 * ni l'horloge du navigateur ni une coupure réseau ne la déplacent (C3).
 *
 * @property int $id
 * @property int $evaluation_id
 * @property int $user_id
 * @property int|null $room_id
 * @property int $number
 * @property int|null $seat
 * @property string $anonymous_code
 * @property int $seed
 * @property AttemptStatus $status
 * @property Carbon $started_at
 * @property Carbon|null $deadline_at
 * @property Carbon|null $submitted_at
 * @property string|null $submitted_by
 * @property Carbon|null $last_seen_at
 * @property float|null $score
 * @property Carbon|null $graded_at
 */
#[Unguarded]
class Attempt extends Model
{
    use HasFactory;

    /** Latence réseau tolérée pour un enregistrement envoyé juste avant la fin. */
    public const GRACE_SECONDS = 5;

    /** Délai laissé à une file hors ligne pour arriver après l'échéance. */
    public const OFFLINE_GRACE_SECONDS = 120;

    protected static function booted(): void
    {
        // Une copie suit l'établissement de son évaluation.
        static::addGlobalScope('institution', fn (Builder $query) => $query->whereHas('evaluation'));
    }

    protected function casts(): array
    {
        return [
            'status' => AttemptStatus::class,
            'started_at' => 'datetime',
            'deadline_at' => 'datetime',
            'submitted_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'graded_at' => 'datetime',
            'score' => 'float',
        ];
    }

    /** @return BelongsTo<Evaluation, $this> */
    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ExamRoom, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(ExamRoom::class, 'room_id');
    }

    /** @return HasMany<AttemptQuestion, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(AttemptQuestion::class)->orderBy('position');
    }

    /** @return HasMany<Answer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class);
    }

    /** @return HasMany<Incident, $this> */
    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class);
    }

    /** Tentatives encore ouvertes dont l'échéance et le délai hors ligne sont passés. */
    #[Scope]
    protected function expired(Builder $query): void
    {
        $query->where('status', AttemptStatus::InProgress)
            ->whereNotNull('deadline_at')
            ->where('deadline_at', '<', now()->subSeconds(self::OFFLINE_GRACE_SECONDS));
    }

    /** Deux signes de vie manqués, plus la latence : le surveillant voit le candidat hors ligne. */
    public static function offlineAfterSeconds(): int
    {
        return 2 * config()->integer('eduflow.exam_heartbeat_s') + 5;
    }

    public function isOpen(): bool
    {
        return $this->status === AttemptStatus::InProgress;
    }

    public function remainingSeconds(): ?int
    {
        return $this->deadline_at === null
            ? null
            : max(0, (int) now()->diffInSeconds($this->deadline_at, false));
    }
}
