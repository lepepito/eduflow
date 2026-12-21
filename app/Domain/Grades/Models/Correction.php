<?php

namespace App\Domain\Grades\Models;

use App\Domain\Assessment\Models\AttemptQuestion;
use App\Domain\Grades\Enums\CorrectionRound;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Note donnée par un correcteur à une réponse ouverte (C7).
 *
 * @property int $grader_id
 * @property CorrectionRound $round
 * @property float $score
 * @property list<float>|null $rubric_scores
 * @property string|null $comment
 */
#[Unguarded]
class Correction extends Model
{
    protected function casts(): array
    {
        return ['round' => CorrectionRound::class, 'score' => 'float', 'rubric_scores' => 'array'];
    }

    /** @return BelongsTo<AttemptQuestion, $this> */
    public function attemptQuestion(): BelongsTo
    {
        return $this->belongsTo(AttemptQuestion::class);
    }

    /** @return BelongsTo<User, $this> */
    public function grader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'grader_id');
    }
}
