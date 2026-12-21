<?php

namespace App\Domain\Assessment\Enums;

/** État d'une évaluation. */
enum EvaluationStatus: string
{
    case Draft = 'draft';
    case Ready = 'ready';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Ready => 'Prête',
        };
    }
}
