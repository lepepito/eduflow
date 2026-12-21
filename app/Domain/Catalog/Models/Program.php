<?php

namespace App\Domain\Catalog\Models;

use App\Support\Tenancy\BelongsToInstitution;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Un cursus : des semestres, qui contiennent des cours.
 *
 * @property int $id
 * @property string $title
 * @property bool $is_published
 */
#[Unguarded]
class Program extends Model
{
    use BelongsToInstitution, HasFactory;

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }

    /** @return HasMany<Semester, $this> */
    public function semesters(): HasMany
    {
        return $this->hasMany(Semester::class)->orderBy('number');
    }

    /** @return HasManyThrough<Course, Semester, $this> */
    public function courses(): HasManyThrough
    {
        return $this->hasManyThrough(Course::class, Semester::class);
    }
}
