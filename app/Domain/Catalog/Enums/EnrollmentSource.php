<?php

namespace App\Domain\Catalog\Enums;

/** Origine d'une inscription (A3). */
enum EnrollmentSource: string
{
    case Individual = 'individual';
    case Import = 'import';
    case Code = 'code';
    case Purchase = 'purchase';
    case Subscription = 'subscription';
    case Program = 'program';

    public function label(): string
    {
        return match ($this) {
            self::Individual => 'Inscription libre',
            self::Import => 'Import CSV',
            self::Code => 'Code d\'accès',
            self::Purchase => 'Achat',
            self::Subscription => 'Abonnement',
            self::Program => 'Cursus',
        };
    }
}
