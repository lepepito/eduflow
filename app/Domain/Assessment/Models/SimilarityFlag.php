<?php

namespace App\Domain\Assessment\Models;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ressemblance suspecte entre deux copies, à examiner par le jury (C8). */
#[Unguarded]
class SimilarityFlag extends Model
{
    protected function casts(): array
    {
        return ['details' => 'array', 'score' => 'float'];
    }

    /** @return BelongsTo<Evaluation, $this> */
    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class);
    }

    /** @return BelongsTo<Attempt, $this> */
    public function attemptA(): BelongsTo
    {
        return $this->belongsTo(Attempt::class, 'attempt_a_id');
    }

    /** @return BelongsTo<Attempt, $this> */
    public function attemptB(): BelongsTo
    {
        return $this->belongsTo(Attempt::class, 'attempt_b_id');
    }
}
