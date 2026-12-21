<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Enums\VersionStatus;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $course_id
 * @property int $number
 * @property VersionStatus $status
 * @property Carbon|null $published_at
 */
#[Unguarded]
class CourseVersion extends Model
{
    protected function casts(): array
    {
        return ['status' => VersionStatus::class, 'published_at' => 'datetime'];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return HasMany<Module, $this> */
    public function modules(): HasMany
    {
        return $this->hasMany(Module::class)->orderBy('position');
    }

    /** @return HasManyThrough<Lesson, Module, $this> */
    public function lessons(): HasManyThrough
    {
        return $this->hasManyThrough(Lesson::class, Module::class)
            ->orderBy('modules.position')
            ->orderBy('lessons.position');
    }

    public function isDraft(): bool
    {
        return $this->status === VersionStatus::Draft;
    }
}
