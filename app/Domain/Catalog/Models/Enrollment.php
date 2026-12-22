<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Enums\EnrollmentSource;
use App\Domain\Catalog\Enums\EnrollmentStatus;
use App\Models\User;
use App\Support\Tenancy\BelongsToInstitutionThroughCourse;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $course_id
 * @property int|null $group_id
 * @property EnrollmentStatus $status
 * @property EnrollmentSource $source
 * @property int|null $waitlist_position
 * @property int $progress_percent
 * @property Carbon|null $last_activity_at
 * @property Carbon|null $reminded_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $ends_at
 */
#[Unguarded]
class Enrollment extends Model
{
    use BelongsToInstitutionThroughCourse, HasFactory;

    protected function casts(): array
    {
        return [
            'status' => EnrollmentStatus::class,
            'source' => EnrollmentSource::class,
            'last_activity_at' => 'datetime',
            'reminded_at' => 'datetime',
            'completed_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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

    /** Inscriptions qui donnent accès au cours : ni en attente, ni annulées, ni expirées. */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereIn('status', [EnrollmentStatus::Active, EnrollmentStatus::Completed])
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    /** Un formateur ne voit que les apprenants de ses propres groupes (§6). */
    #[Scope]
    protected function visibleTo(Builder $query, User $trainer): void
    {
        $query->whereHas('group', fn (Builder $q) => $q->where('trainer_id', $trainer->id));
    }
}
