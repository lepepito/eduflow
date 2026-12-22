<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Assessment\Models\Evaluation;
use App\Domain\Catalog\Enums\AssessmentMode;
use App\Domain\Catalog\Enums\VersionStatus;
use App\Domain\Community\Models\ForumThread;
use App\Domain\Grades\Models\GradingComponent;
use App\Domain\Learning\Models\Badge;
use App\Models\User;
use App\Support\Tenancy\BelongsToInstitution;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * L'identité stable d'un cours. Son contenu vit dans des versions : un brouillon
 * que le formateur modifie, et une version publiée que les apprenants suivent (A1).
 *
 * @property int $id
 * @property int $institution_id
 * @property int $owner_id
 * @property int|null $current_version_id
 * @property string $title
 * @property string $slug
 * @property string $code
 * @property string $cover
 * @property int|null $capacity
 * @property int $price_cents
 * @property AssessmentMode $assessment_mode
 * @property string $pass_mark
 * @property array<string, int>|null $points Points par activité (E3). Null : le cours n'en donne pas.
 */
#[Unguarded]
class Course extends Model
{
    use BelongsToInstitution, HasFactory;

    /** Couleurs de protège-cahier proposées pour la couverture. */
    public const COVERS = ['bleu', 'rouge', 'vert', 'jaune', 'violet', 'orange', 'turquoise', 'rose'];

    /** Mêmes valeurs par défaut qu'en base, pour un modèle tout juste créé. */
    protected $attributes = [
        'cover' => 'bleu',
        'hours' => 0,
        'price_cents' => 0,
        'assessment_mode' => 'jury',
        'pass_mark' => 10,
        'is_listed' => true,
    ];

    protected function casts(): array
    {
        return [
            'assessment_mode' => AssessmentMode::class,
            'is_listed' => 'boolean',
            'pass_mark' => 'decimal:2',
            'points' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<Semester, $this> */
    public function semester(): BelongsTo
    {
        return $this->belongsTo(Semester::class);
    }

    /** @return HasMany<CourseVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(CourseVersion::class)->orderByDesc('number');
    }

    /**
     * Version suivie par les apprenants.
     *
     * @return BelongsTo<CourseVersion, $this>
     */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(CourseVersion::class, 'current_version_id');
    }

    /**
     * Version en préparation, s'il y en a une.
     *
     * @return HasOne<CourseVersion, $this>
     */
    public function draftVersion(): HasOne
    {
        return $this->hasOne(CourseVersion::class)->where('status', VersionStatus::Draft);
    }

    /** @return HasMany<Group, $this> */
    public function groups(): HasMany
    {
        return $this->hasMany(Group::class);
    }

    /** @return HasMany<Enrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** @return HasMany<AccessCode, $this> */
    public function accessCodes(): HasMany
    {
        return $this->hasMany(AccessCode::class);
    }

    /** @return HasMany<Evaluation, $this> */
    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class);
    }

    /** @return HasMany<GradingComponent, $this> */
    public function gradingComponents(): HasMany
    {
        return $this->hasMany(GradingComponent::class);
    }

    /** @return HasMany<ForumThread, $this> */
    public function threads(): HasMany
    {
        return $this->hasMany(ForumThread::class);
    }

    /** @return HasMany<Badge, $this> */
    public function badges(): HasMany
    {
        return $this->hasMany(Badge::class);
    }

    /** Cours visibles au catalogue : publiés et référencés. */
    #[Scope]
    protected function listed(Builder $query): void
    {
        $query->where('is_listed', true)->whereNotNull('current_version_id');
    }

    /** Cours qu'un formateur a créés ou dans lesquels il anime un groupe. */
    #[Scope]
    protected function taughtBy(Builder $query, User $trainer): void
    {
        $query->where(fn (Builder $q) => $q
            ->where('owner_id', $trainer->id)
            ->orWhereHas('groups', fn (Builder $g) => $g->where('trainer_id', $trainer->id)));
    }

    public function isFree(): bool
    {
        return $this->price_cents === 0;
    }

    /** Places restantes, ou null si le cours n'a pas de quota. */
    public function seatsLeft(): ?int
    {
        return $this->capacity === null
            ? null
            : max(0, $this->capacity - $this->enrollments()->active()->count());
    }
}
