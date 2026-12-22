<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Models\Institution;
use Carbon\CarbonInterface;

/**
 * Format des dates et des notes choisi par l'établissement (§8). Les notes sont toujours calculées
 * et gardées sur 20 : seul leur affichage change d'échelle.
 */
final readonly class DisplayFormats
{
    public const DATES = ['text', 'numeric', 'iso'];

    public const SCALES = [20, 100, 10];

    private function __construct(public string $date, public int $scale) {}

    public static function of(?Institution $institution): self
    {
        $institution ??= new Institution;

        return new self($institution->setting('date_format'), $institution->setting('grade_scale'));
    }

    public function date(CarbonInterface $date): string
    {
        return match ($this->date) {
            'numeric' => $date->format('d/m/Y'),
            'iso' => $date->format('Y-m-d'),
            default => $date->locale('fr')->isoFormat('D MMMM YYYY'),
        };
    }

    /** 14.71 donne « 14,71 » sur 20, et « 73,55 » sur 100. */
    public function score(float $value): string
    {
        return rtrim(rtrim(number_format($value * $this->scale / 20, 2, ',', ''), '0'), ',');
    }
}
