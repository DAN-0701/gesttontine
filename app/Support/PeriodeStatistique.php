<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Résolution commune des filtres de période utilisés par les graphiques.
 *
 * Les valeurs incorrectes sont ignorées et remplacées par une période sûre :
 * un graphique doit toujours pouvoir être rendu, même avec une requête invalide.
 */
class PeriodeStatistique
{
    public const TYPES = ['mois', 'trimestre', 'annee', 'personnalise'];

    /**
     * @param  array<string, mixed>  $filtres
     * @return array{type:string,start:Carbon,end:Carbon,granularite:string,libelle:string,buckets:array<int,array{key:string,label:string,tooltip:string}>,filtres:array<string,mixed>}
     */
    public static function resoudre(array $filtres): array
    {
        $type = in_array($filtres['periode'] ?? null, self::TYPES, true)
            ? (string) $filtres['periode']
            : 'mois';

        $aujourdhui = Carbon::today();

        if ($type === 'mois') {
            $mois = self::moisValide((string) ($filtres['reference'] ?? '')) ?? $aujourdhui->copy();
            $start = $mois->copy()->startOfMonth();
            $end = $mois->copy()->endOfDay()->endOfMonth();
        } elseif ($type === 'trimestre') {
            $annee = self::anneeValide($filtres['annee'] ?? null) ?? $aujourdhui->year;
            $trimestre = self::trimestreValide($filtres['trimestre'] ?? null)
                ?? (int) ceil($aujourdhui->month / 3);
            $start = Carbon::create($annee, (($trimestre - 1) * 3) + 1, 1)->startOfDay();
            $end = $start->copy()->addMonths(3)->subDay()->endOfDay();
        } elseif ($type === 'annee') {
            $annee = self::anneeValide($filtres['annee'] ?? null) ?? $aujourdhui->year;
            $start = Carbon::create($annee, 1, 1)->startOfDay();
            $end = Carbon::create($annee, 12, 31)->endOfDay();
        } else {
            $start = self::dateValide((string) ($filtres['date_debut'] ?? ''));
            $end = self::dateValide((string) ($filtres['date_fin'] ?? ''));

            if (! $start || ! $end) {
                $start = $aujourdhui->copy()->subDays(29)->startOfDay();
                $end = $aujourdhui->copy()->endOfDay();
            }

            if ($start->greaterThan($end)) {
                [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
            }
        }

        $granularite = $type === 'personnalise' && $start->diffInDays($end) > 62
            ? 'mois'
            : ($type === 'mois' ? 'jour' : ($type === 'personnalise' ? 'jour' : 'mois'));

        $libelle = sprintf(
            'Du %s au %s · lecture par %s',
            $start->format('d/m/Y'),
            $end->format('d/m/Y'),
            $granularite === 'jour' ? 'jour' : 'mois',
        );

        return [
            'type' => $type,
            'start' => $start,
            'end' => $end,
            'granularite' => $granularite,
            'libelle' => $libelle,
            'buckets' => self::buckets($start, $end, $granularite),
            'filtres' => [
                'periode' => $type,
                'libelle' => $libelle,
                'reference' => $start->format('Y-m'),
                'annee' => $start->year,
                'trimestre' => (int) ceil($start->month / 3),
                'date_debut' => $start->toDateString(),
                'date_fin' => $end->toDateString(),
                'granularite' => $granularite,
            ],
        ];
    }

    /**
     * Expression SQL portable pour regrouper une date par jour ou par mois.
     * Le nom de colonne est interne et validé avant d'être injecté. Les noms
     * qualifiés (table.colonne) sont autorisés pour lever les ambiguïtés.
     */
    public static function expressionDate(string $colonne, string $granularite): string
    {
        if (! preg_match('/^[a-z_][a-z0-9_]*(?:\.[a-z_][a-z0-9_]*)?$/i', $colonne)) {
            throw new InvalidArgumentException('Nom de colonne invalide.');
        }

        $format = $granularite === 'jour' ? '%Y-%m-%d' : '%Y-%m';

        if (DB::connection()->getDriverName() === 'sqlite') {
            return "strftime('{$format}', {$colonne})";
        }

        return "DATE_FORMAT({$colonne}, '{$format}')";
    }

    private static function moisValide(string $valeur): ?Carbon
    {
        if (! preg_match('/^(\d{4})-(\d{2})$/', $valeur, $parts)) {
            return null;
        }

        $annee = (int) $parts[1];
        $mois = (int) $parts[2];

        if ($annee < 2000 || $annee > 2100 || ! checkdate($mois, 1, $annee)) {
            return null;
        }

        return Carbon::create($annee, $mois, 1)->startOfDay();
    }

    private static function dateValide(string $valeur): ?Carbon
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valeur, $parts)) {
            return null;
        }

        $annee = (int) $parts[1];
        $mois = (int) $parts[2];
        $jour = (int) $parts[3];

        if ($annee < 2000 || $annee > 2100 || ! checkdate($mois, $jour, $annee)) {
            return null;
        }

        return Carbon::create($annee, $mois, $jour)->startOfDay();
    }

    private static function anneeValide(mixed $valeur): ?int
    {
        $annee = filter_var($valeur, FILTER_VALIDATE_INT);

        return $annee !== false && $annee >= 2000 && $annee <= 2100 ? (int) $annee : null;
    }

    private static function trimestreValide(mixed $valeur): ?int
    {
        $trimestre = filter_var($valeur, FILTER_VALIDATE_INT);

        return $trimestre !== false && $trimestre >= 1 && $trimestre <= 4 ? (int) $trimestre : null;
    }

    /**
     * @return array<int,array{key:string,label:string,tooltip:string}>
     */
    private static function buckets(Carbon $start, Carbon $end, string $granularite): array
    {
        $buckets = [];

        if ($granularite === 'jour') {
            for ($date = $start->copy()->startOfDay(); $date->lessThanOrEqualTo($end); $date->addDay()) {
                $buckets[] = [
                    'key' => $date->format('Y-m-d'),
                    'label' => $date->format('d/m'),
                    'tooltip' => $date->format('d/m/Y'),
                ];
            }

            return $buckets;
        }

        for ($date = $start->copy()->startOfMonth(); $date->lessThanOrEqualTo($end); $date->addMonth()) {
            $buckets[] = [
                'key' => $date->format('Y-m'),
                'label' => $date->format('m/Y'),
                'tooltip' => $date->format('m/Y'),
            ];
        }

        return $buckets;
    }
}
