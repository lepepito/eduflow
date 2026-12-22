<?php

namespace App\Domain\Live\Models;

use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Group;
use App\Domain\Content\Models\Media;
use App\Models\User;
use App\Support\Tenancy\BelongsToInstitutionThroughCourse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Classe en direct (D1).
 *
 * @property int $id
 * @property int $course_id
 * @property int|null $group_id
 * @property int $host_id
 * @property string $title
 * @property CarbonImmutable $starts_at
 * @property int $duration_min
 * @property bool $is_recorded
 * @property bool $learners_can_draw
 * @property array<int, int>|null $breakouts
 * @property CarbonImmutable|null $opened_at
 * @property CarbonImmutable|null $closed_at
 * @property int|null $recording_id
 */
#[Unguarded]
class LiveSession extends Model
{
    use BelongsToInstitutionThroughCourse;

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'reminded_at' => 'datetime',
            'is_recorded' => 'boolean',
            'learners_can_draw' => 'boolean',
            'breakouts' => 'array',
        ];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return BelongsTo<User, $this> */
    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    /** @return BelongsTo<Media, $this> */
    public function recording(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'recording_id');
    }

    /** @return HasMany<LiveAttendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(LiveAttendance::class);
    }

    /** @return HasMany<LiveMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(LiveMessage::class);
    }

    /** @return HasMany<LiveStroke, $this> */
    public function strokes(): HasMany
    {
        return $this->hasMany(LiveStroke::class);
    }

    /** « scheduled », « live », « ended », ou « missed » si le formateur n'a jamais ouvert la salle. */
    public function state(): string
    {
        return match (true) {
            $this->closed_at !== null => 'ended',
            $this->opened_at !== null => 'live',
            $this->starts_at->addMinutes($this->duration_min)->isPast() => 'missed',
            default => 'scheduled',
        };
    }

    /** Salle d'une personne : 0 pour la salle commune. */
    public function roomOf(User $user): int
    {
        return $this->breakouts[$user->id] ?? 0;
    }

    /**
     * Les apprenants attendus : les inscrits actifs, du groupe visé s'il y en a un.
     *
     * @return Builder<User>
     */
    public function expected(): Builder
    {
        return User::whereIn('id', $this->course->enrollments()->active()
            ->when($this->group_id !== null, fn (Builder $q) => $q->where('group_id', $this->group_id))
            ->select('user_id'));
    }

    /** Les classes ouvertes à un apprenant : celles de ses cours, pour tous ou pour son groupe. */
    #[Scope]
    protected function forLearner(Builder $query, User $learner): void
    {
        $query->whereExists(fn ($q) => $q->selectRaw('1')->from('enrollments')
            ->where('enrollments.user_id', $learner->id)
            ->whereColumn('enrollments.course_id', 'live_sessions.course_id')
            ->whereIn('enrollments.status', ['active', 'completed'])
            ->where(fn ($w) => $w->whereNull('live_sessions.group_id')->orWhereColumn('enrollments.group_id', 'live_sessions.group_id')));
    }
}
