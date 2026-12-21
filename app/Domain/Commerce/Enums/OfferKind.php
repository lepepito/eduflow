<?php

namespace App\Domain\Commerce\Enums;

/** Nature d'une offre (E1). */
enum OfferKind: string
{
    case Pack = 'pack';
    case Subscription = 'subscription';

    public function label(): string
    {
        return match ($this) {
            self::Pack => 'Pack',
            self::Subscription => 'Abonnement',
        };
    }
}
