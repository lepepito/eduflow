<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $key Identifiant commun à toutes les versions du cours.
 * @property int $position
 * @property string $title
 * @property array<string, mixed>|null $unlock_rule
 */
#[Unguarded]
class Module extends Model
{
    protected static function booted(): void
    {
        static::creating(fn (self $module) => $module->key ??= (string) Str::uuid());
    }

    protected function casts(): array
    {
        return ['unlock_rule' => 'array'];
    }

    /** @return BelongsTo<CourseVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(CourseVersion::class, 'course_version_id');
    }

    /** @return HasMany<Lesson, $this> */
    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class)->orderBy('position')->chaperone('module');
    }
}
