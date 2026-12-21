<?php

namespace App\Domain\Grades\Enums;

/** Passage de correction (C7). */
enum CorrectionRound: string
{
    case First = 'first';
    case Second = 'second';
    case Arbitration = 'arbitration';

    public function label(): string
    {
        return match ($this) {
            self::First => '1re correction',
            self::Second => '2e correction',
            self::Arbitration => 'Arbitrage',
        };
    }
}
