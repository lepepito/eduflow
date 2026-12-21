<?php

namespace App\Domain\Assessment\Models;

use App\Domain\Assessment\Enums\QuestionType;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Énoncé, options, corrigé et barème sont chiffrés en base (§8 : protection des sujets).
 *
 * @property int $id
 * @property int $bank_id
 * @property QuestionType $type
 * @property string $theme
 * @property int $difficulty
 * @property float $points
 * @property int $weight
 * @property string $statement
 * @property array<string, mixed>|null $options
 * @property array<string, mixed>|null $solution
 * @property list<array{label: string, points: float}>|null $rubric
 * @property string|null $explanation
 * @property array<string, mixed>|null $stats
 */
#[Unguarded]
class Question extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        // Une question suit l'établissement de sa banque.
        static::addGlobalScope('institution', fn (Builder $query) => $query->whereHas('bank'));
    }

    protected function casts(): array
    {
        return [
            'type' => QuestionType::class,
            'points' => 'float',
            'statement' => 'encrypted',
            'options' => 'encrypted:array',
            'solution' => 'encrypted:array',
            'rubric' => 'encrypted:array',
            'explanation' => 'encrypted',
            'stats' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<QuestionBank, $this> */
    public function bank(): BelongsTo
    {
        return $this->belongsTo(QuestionBank::class, 'bank_id');
    }
}
