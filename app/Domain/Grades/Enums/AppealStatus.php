<?php

namespace App\Domain\Grades\Enums;

/** État d'un recours. */
enum AppealStatus: string
{
    case Open = 'open';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'En attente',
            self::Accepted => 'Accepté',
            self::Rejected => 'Rejeté',
        };
    }
}
