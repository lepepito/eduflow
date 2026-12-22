<?php

namespace App\Domain\Identity\Models;

use App\Domain\Catalog\Models\Course;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $city
 * @property array<string, mixed>|null $settings
 */
#[Unguarded]
class Institution extends Model
{
    use HasFactory;

    /** Réglages d'un établissement qui n'a rien changé. */
    public const DEFAULTS = [
        'date_format' => 'text',
        'grade_scale' => 20,
        'incident_retention_months' => 12,
        'live_retention_months' => 12,
        'notice_retention_months' => 6,
    ];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<Course, $this> */
    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    /** @return array<string, mixed> */
    public function allSettings(): array
    {
        return [...self::DEFAULTS, ...array_intersect_key($this->settings ?? [], self::DEFAULTS)];
    }

    public function setting(string $key): mixed
    {
        return $this->allSettings()[$key];
    }
}
