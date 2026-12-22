<?php

namespace App\Domain\Assessment\Services;

use App\Domain\Assessment\Models\Attempt;

/** Accusé d'enregistrement : la copie telle qu'elle est en base, et les réponses que le navigateur peut oublier. */
final readonly class SavedAnswers
{
    /** @param list<array{question_id: int, seq: int}> $confirmed */
    public function __construct(public Attempt $attempt, public array $confirmed) {}
}
