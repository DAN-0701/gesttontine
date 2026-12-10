<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Formatage uniforme des dates en français.
 *
 * Exemples :
 * - DateFr::date('2026-12-03')          => 03/12/2026
 * - DateFr::dateTime('2026-12-03 11:59') => 03/12/2026 à 11h59
 * - DateFr::long('2026-12-03')           => 03 décembre 2026
 */
class DateFr
{
    public static function date($value, string $fallback = '-'): string
    {
        $date = self::parse($value);

        return $date ? $date->format('d/m/Y') : $fallback;
    }

    public static function dateTime($value, string $fallback = '-'): string
    {
        $date = self::parse($value);

        return $date ? $date->format('d/m/Y \à H\hi') : $fallback;
    }

    public static function long($value, string $fallback = '-'): string
    {
        $date = self::parse($value);

        if (! $date) {
            return $fallback;
        }

        $mois = [
            1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril',
            5 => 'mai', 6 => 'juin', 7 => 'juillet', 8 => 'août',
            9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre',
        ];

        return $date->format('d').' '.$mois[(int) $date->format('n')].' '.$date->format('Y');
    }

    public static function longDateTime($value, string $fallback = '-'): string
    {
        $date = self::parse($value);

        return $date ? self::long($date).' à '.$date->format('H\hi') : $fallback;
    }

    private static function parse($value): ?CarbonInterface
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            return $value;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
