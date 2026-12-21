<?php

namespace App\Domain\Assessment\Enums;

/** État d'une tentative. */
enum AttemptStatus: string
{
    case InProgress = 'in_progress';
    case Submitted = 'submitted';
    case Graded = 'graded';

    public function label(): string
    {
        return match ($this) {
            self::InProgress => 'En cours',
            self::Submitted => 'Remise',
            self::Graded => 'Corrigée',
        };
    }
}
