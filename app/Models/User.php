<?php

namespace App\Models;

use App\Domain\Assessment\Models\Attempt;
use App\Domain\Catalog\Models\Course;
use App\Domain\Catalog\Models\Enrollment;
use App\Domain\Catalog\Models\Group;
use App\Domain\Certification\Models\Certificate;
use App\Domain\Grades\Models\Grade;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Accommodation;
use App\Domain\Identity\Models\Institution;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property int|null $institution_id
 * @property string $name
 * @property string $email
 * @property string|null $registration_number
 * @property string $locale
 * @property bool $is_active
 * @property Carbon|null $last_seen_at
 */
#[Fillable(['name', 'email', 'password', 'institution_id', 'registration_number', 'locale', 'is_active', 'last_seen_at'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable, TwoFactorAuthenticatable;

    protected $attributes = ['locale' => 'fr', 'is_active' => true];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Institution, $this> */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    /** @return HasOne<Accommodation, $this> */
    public function accommodation(): HasOne
    {
        return $this->hasOne(Accommodation::class);
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** @return HasMany<Course, $this> */
    public function ownedCourses(): HasMany
    {
        return $this->hasMany(Course::class, 'owner_id');
    }

    /** @return HasMany<Group, $this> */
    public function taughtGroups(): HasMany
    {
        return $this->hasMany(Group::class, 'trainer_id');
    }

    /** @return HasMany<Attempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(Attempt::class);
    }

    /** @return HasMany<Grade, $this> */
    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class);
    }

    /** @return HasMany<Certificate, $this> */
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    /** Rôle principal : il choisit la page d'accueil après la connexion. */
    public function mainRole(): Role
    {
        foreach ([Role::Admin, Role::Manager, Role::Trainer, Role::Proctor] as $role) {
            if ($this->hasRole($role)) {
                return $role;
            }
        }

        return Role::Learner;
    }

    /** Un formateur enseigne un cours s'il en est l'auteur ou s'il y anime un groupe. */
    public function teaches(Course $course): bool
    {
        return $course->owner_id === $this->id
            || $this->taughtGroups()->where('course_id', $course->id)->exists();
    }

    public function isEnrolledIn(Course $course): bool
    {
        return $this->enrollments()->active()->where('course_id', $course->id)->exists();
    }

    public function extraTimePercent(): int
    {
        return $this->accommodation->extra_time_percent ?? 0;
    }
}
