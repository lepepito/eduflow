<?php

namespace App\Domain\Catalog\Models;

use App\Models\User;
use App\Support\Tenancy\BelongsToInstitutionThroughCourse;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un groupe d'apprenants, suivi par un formateur. C'est lui qui borne ce qu'un
 * formateur peut voir : « un formateur n'accède qu'aux données de ses propres groupes » (§6).
 *
 * @property int $id
 * @property int $trainer_id
 * @property string $name
 */
#[Unguarded]
class Group extends Model
{
    use BelongsToInstitutionThroughCourse;

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<User, $this> */
    public function trainer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'trainer_id');
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }
}
