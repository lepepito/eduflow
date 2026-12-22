<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Assessment\Enums\EvaluationKind;
use App\Domain\Assessment\Enums\EvaluationStatus;
use App\Domain\Catalog\Models\Course;
use App\Domain\Grades\Models\Grade;
use App\Models\User;
use App\Support\Tenancy\BelongsToInstitutionThroughCourse;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Quiz, devoir ou examen. Les questions ne sont pas listées ici : elles sont tirées
 * au sort pour chaque candidat selon `draw_rules` (C2).
 *
 * @property int $id
 * @property int $course_id
 * @property string $title
 * @property EvaluationKind $kind
 * @property EvaluationStatus $status
 * @property Carbon|null $opens_at
 * @property Carbon|null $closes_at
 * @property Carbon|null $reminded_at
 * @property int|null $duration_min
 * @property list<array{bank_id: int, theme: string|null, difficulty: int|null, count: int}> $draw_rules
 * @property array<string, mixed>|null $access_rule
 * @property bool $shuffle_questions
 * @property bool $shuffle_options
 * @property bool $secure_mode
 * @property int|null $max_attempts
 * @property string $pass_score
 * @property bool $double_marking
 * @property string $marking_gap
 * @property array<string, mixed>|null $stats
 */
#[Unguarded]
class Evaluation extends Model
{
    use BelongsToInstitutionThroughCourse, HasFactory;

    /** Mêmes valeurs par défaut qu'en base, pour un modèle tout juste créé. */
    protected $attributes = [
        'status' => 'draft',
        'shuffle_questions' => true,
        'shuffle_options' => true,
        'secure_mode' => false,
        'pass_score' => 10,
        'double_marking' => false,
        'marking_gap' => 2,
    ];

    protected function casts(): array
    {
        return [
            'kind' => EvaluationKind::class,
            'status' => EvaluationStatus::class,
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'reminded_at' => 'datetime',
            'draw_rules' => 'array',
            'access_rule' => 'array',
            'shuffle_questions' => 'boolean',
            'shuffle_options' => 'boolean',
            'secure_mode' => 'boolean',
            'double_marking' => 'boolean',
            'pass_score' => 'decimal:2',
            'marking_gap' => 'decimal:2',
            'stats' => 'array',
        ];
    }

    /** @return BelongsTo<Course, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ExamRoom, $this> */
    public function rooms(): HasMany
    {
        return $this->hasMany(ExamRoom::class);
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

    public function isExam(): bool
    {
        return $this->kind === EvaluationKind::Exam;
    }

    /** upcoming, open ou closed : la fenêtre de temps se lit toujours à l'heure du serveur. */
    public function window(): string
    {
        return match (true) {
            $this->opens_at !== null && $this->opens_at->isFuture() => 'upcoming',
            $this->closes_at !== null && $this->closes_at->isPast() => 'closed',
            default => 'open',
        };
    }

    public function questionCount(): int
    {
        return (int) array_sum(array_column($this->draw_rules, 'count'));
    }
}
