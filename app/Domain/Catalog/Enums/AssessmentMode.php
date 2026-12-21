<?php

namespace App\Domain\Catalog\Enums;

/** Façon de valider un cours. */
enum AssessmentMode: string
{
    case Jury = 'jury';
    case Automatic = 'automatic';

    public function label(): string
    {
        return match ($this) {
            self::Jury => 'Validation par un jury',
            self::Automatic => 'Validation automatique',
        };
    }
}
