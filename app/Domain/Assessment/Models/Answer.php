<?php

namespace App\Domain\Assessment\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dernière réponse enregistrée d'un candidat à une question (C4).
 *
 * @property int $question_id
 * @property array<string, mixed>|null $value
 * @property int $seq
 */
#[Unguarded]
class Answer extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['value' => 'array', 'saved_at' => 'datetime'];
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
}
