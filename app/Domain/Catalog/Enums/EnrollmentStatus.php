<?php

namespace App\Domain\Catalog\Enums;

/** État d'une inscription (A3). */
enum EnrollmentStatus: string
{
    case Active = 'active';
    case Waitlisted = 'waitlisted';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Waitlisted => 'En liste d\'attente',
            self::Completed => 'Terminée',
            self::Cancelled => 'Annulée',
        };
    }
}
