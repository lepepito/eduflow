<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Catalog\Enums\LessonType;
use App\Domain\Content\Models\Media;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $key Identifiant commun à toutes les versions du cours.
 * @property int $position
 * @property string $title
 * @property LessonType $type
 * @property array<string, mixed>|null $content Document TipTap.
 * @property array<string, mixed>|null $unlock_rule
 * @property list<string>|null $themes Thèmes des questions que la leçon explique (A5).
 * @property bool $is_required
 */
#[Unguarded]
class Lesson extends Model
{
    protected static function booted(): void
    {
        static::creating(fn (self $lesson) => $lesson->key ??= (string) Str::uuid());
    }

    protected function casts(): array
    {
        return [
            'type' => LessonType::class,
            'content' => 'array',
            'unlock_rule' => 'array',
            'themes' => 'array',
            'is_required' => 'boolean',
        ];
    }

    /** @return BelongsTo<Module, $this> */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    /** @return BelongsTo<Media, $this> */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /** @return BelongsTo<Evaluation, $this> */
    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class);
    }
}
