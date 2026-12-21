<?php

namespace App\Domain\Assessment\Exceptions;

use App\Domain\Assessment\Models\Evaluation;
use RuntimeException;

class NotEnoughQuestions extends RuntimeException
{
    /** @param array<string, mixed> $rule */
    public function __construct(Evaluation $evaluation, array $rule, int $available)
    {
        $criteria = implode(', ', array_filter([
            isset($rule['theme']) ? "thème « {$rule['theme']} »" : null,
            isset($rule['difficulty']) ? "difficulté {$rule['difficulty']}" : null,
        ])) ?: 'toute la banque';

        parent::__construct("« {$evaluation->title} » demande {$rule['count']} questions ({$criteria}), mais seulement {$available} sont disponibles.");
    }
}
