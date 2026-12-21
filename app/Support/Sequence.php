<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Compteur annuel sans trou ni doublon, pour les factures et les certificats. */
final class Sequence
{
    /** Exemple : Sequence::next('FA') donne « FA-2026-000123 ». */
    public static function next(string $prefix): string
    {
        $year = now()->year;
        $name = "{$prefix}-{$year}";

        $value = DB::transaction(function () use ($name): int {
            DB::table('sequences')->insertOrIgnore(['name' => $name, 'value' => 0]);
            // Le verrou fait attendre une seconde demande : deux documents n'ont jamais le même numéro.
            $value = (int) DB::table('sequences')->where('name', $name)->lockForUpdate()->value('value') + 1;
            DB::table('sequences')->where('name', $name)->update(['value' => $value]);

            return $value;
        });

        return sprintf('%s-%d-%06d', $prefix, $year, $value);
    }
}
