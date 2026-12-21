<?php

namespace App\Domain\Grades\Enums;

/** Cycle d'une note : brouillon, validée par le jury, publiée (C9). */
enum GradeStatus: string
{
    case Draft = 'draft';
    case Validated = 'validated';
    case Published = 'published';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'À valider',
            self::Validated => 'Validée',
            self::Published => 'Publiée',
        };
    }
}
