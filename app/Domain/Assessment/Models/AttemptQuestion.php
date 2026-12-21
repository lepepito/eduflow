<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Grades\Models\Correction;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Une question de la copie figée du candidat, avec sa note.
 *
 * @property int $id
 * @property int $attempt_id
 * @property int $question_id
 * @property int $position
 * @property float $points
 * @property array<string, list<string>>|null $option_order
 * @property float|null $score
 * @property bool $needs_arbitration
 */
#[Unguarded]
class AttemptQuestion extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'option_order' => 'array',
            'points' => 'float',
            'score' => 'float',
            'needs_arbitration' => 'boolean',
        ];
    }

    /** @return BelongsTo<Attempt, $this> */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(Attempt::class);
    }

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    /** @return HasMany<Correction, $this> */
    public function corrections(): HasMany
    {
        return $this->hasMany(Correction::class);
    }
}
