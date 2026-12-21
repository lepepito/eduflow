<?php

namespace App\Domain\Grades\Models;

use App\Domain\Assessment\Models\Attempt;
use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Catalog\Models\Course;
use App\Domain\Grades\Enums\GradeStatus;
use App\Domain\Grades\Exceptions\PublishedGradeIsLocked;
use App\Models\User;
use App\Support\Tenancy\BelongsToInstitutionThroughCourse;
use Closure;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Note sur 20 d'une évaluation, ou note finale du cours si `evaluation_id` est vide.
 *
 * Une note publiée est verrouillée : seule l'action RectifyGrade peut la changer,
 * et elle écrit toujours la trace correspondante (§6, recette n°5).
 *
 * @property int $id
 * @property int $user_id
 * @property int $course_id
 * @property int|null $evaluation_id
 * @property int|null $attempt_id
 * @property float $value
 * @property GradeStatus $status
 * @property Carbon|null $validated_at
 * @property Carbon|null $published_at
 */
#[Unguarded]
class Grade extends Model
{
    use BelongsToInstitutionThroughCourse;

    private static bool $rectifying = false;

    protected static function booted(): void
    {
        static::updating(function (self $grade): void {
            $wasPublished = $grade->getOriginal('status') === GradeStatus::Published;

            if ($wasPublished && ! self::$rectifying && $grade->isDirty(['value', 'status', 'user_id', 'evaluation_id'])) {
                throw new PublishedGradeIsLocked;
            }
        });

        static::deleting(function (self $grade): void {
            if ($grade->status === GradeStatus::Published) {
                throw new PublishedGradeIsLocked;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'value' => 'float',
            'status' => GradeStatus::class,
            'validated_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    /**
     * Ouvre le verrou le temps d'une rectification tracée.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function whileRectifying(Closure $callback): mixed
    {
        self::$rectifying = true;

        try {
            return $callback();
        } finally {
            self::$rectifying = false;
        }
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

    /** @return BelongsTo<Evaluation, $this> */
    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class);
    }

    /** @return BelongsTo<Attempt, $this> */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(Attempt::class);
    }

    /** @return HasMany<GradeRectification, $this> */
    public function rectifications(): HasMany
    {
        return $this->hasMany(GradeRectification::class)->orderByDesc('id');
    }

    /** @return HasMany<Appeal, $this> */
    public function appeals(): HasMany
    {
        return $this->hasMany(Appeal::class)->latest();
    }

    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('status', GradeStatus::Published);
    }

    #[Scope]
    protected function finals(Builder $query): void
    {
        $query->whereNull('evaluation_id');
    }

    public function isPublished(): bool
    {
        return $this->status === GradeStatus::Published;
    }
}
