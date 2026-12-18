<?php

namespace Modules\Association\Services;

use App\Support\PeriodeStatistique;
use Illuminate\Support\Facades\DB;
use Modules\Association\Models\Association;

/**
 * Statistiques d'inscription des associations, à périmètre plateforme.
 */
class StatistiquesAssociationService
{
    /**
     * Évolution du nombre d'associations inscrites, alignée sur la période.
     *
     * @param  array<string,mixed>  $periode
     * @return array<int,array{label:string,tooltip:string,total:int}>
     */
    public function inscriptionsParPeriode(array $periode): array
    {
        $expression = PeriodeStatistique::expressionDate(
            'associations.created_at',
            $periode['granularite']
        );

        $parCle = Association::query()
            ->whereBetween('created_at', [$periode['start'], $periode['end']])
            ->selectRaw("{$expression} as cle, count(*) as total")
            ->groupBy(DB::raw($expression))
            ->get()
            ->mapWithKeys(fn ($row) => [(string) $row->cle => (int) $row->total])
            ->all();

        return array_map(
            fn (array $bucket) => [
                'label' => $bucket['label'],
                'tooltip' => $bucket['tooltip'],
                'total' => (int) ($parCle[$bucket['key']] ?? 0),
            ],
            $periode['buckets']
        );
    }
}
