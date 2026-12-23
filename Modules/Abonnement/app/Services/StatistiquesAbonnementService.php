<?php

namespace Modules\Abonnement\Services;

use App\Support\PeriodeStatistique;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Abonnement\Models\Abonnement;
use Modules\Abonnement\Models\AssociationAbonnement;
use Modules\Abonnement\Models\SouscriptionAbonnement;

/**
 * Statistiques d'abonnement lues directement sur les tables métier.
 *
 * Seules les souscriptions payées sont des revenus : les souscriptions en
 * attente ou annulées ne génèrent aucun encaissement.
 */
class StatistiquesAbonnementService
{
    /**
     * Revenus et nombre d'achats par formule sur la période.
     *
     * @param  array<string,mixed>  $periode
     * @return array<int,array{abonnement_id:int,nom:string,achats:int,revenus:float}>
     */
    public function revenusParFormule(array $periode): array
    {
        return Abonnement::query()
            ->leftJoin('souscriptions_abonnement', function ($join) use ($periode) {
                $join->on('souscriptions_abonnement.abonnement_id', '=', 'abonnements.id')
                    ->where('souscriptions_abonnement.statut', 'paye')
                    ->whereBetween('souscriptions_abonnement.date_souscription', [$periode['start'], $periode['end']]);
            })
            ->selectRaw(
                'abonnements.id as abonnement_id,
                 abonnements.nom as nom,
                 count(souscriptions_abonnement.id) as achats,
                 coalesce(sum(souscriptions_abonnement.montant_paye), 0) as revenus'
            )
            ->groupBy('abonnements.id', 'abonnements.nom')
            ->orderByDesc('revenus')
            ->orderBy('abonnements.nom')
            ->get()
            ->map(fn ($row) => [
                'abonnement_id' => (int) $row->abonnement_id,
                'nom' => (string) $row->nom,
                'achats' => (int) $row->achats,
                'revenus' => (float) $row->revenus,
            ])
            ->values()
            ->all();
    }

    /**
     * Évolution des revenus d'abonnements, alignée sur les buckets de période.
     *
     * @param  array<string,mixed>  $periode
     * @return array<int,array{label:string,tooltip:string,total:float,achats:int}>
     */
    public function evolutionRevenus(array $periode): array
    {
        $expression = PeriodeStatistique::expressionDate(
            'souscriptions_abonnement.date_souscription',
            $periode['granularite']
        );

        $parCle = SouscriptionAbonnement::query()
            ->where('statut', 'paye')
            ->whereBetween('date_souscription', [$periode['start'], $periode['end']])
            ->selectRaw("{$expression} as cle, sum(montant_paye) as total, count(*) as achats")
            ->groupBy(DB::raw($expression))
            ->get()
            ->mapWithKeys(fn ($row) => [(string) $row->cle => $row])
            ->all();

        return array_map(
            fn (array $bucket) => [
                'label' => $bucket['label'],
                'tooltip' => $bucket['tooltip'],
                'total' => (float) ($parCle[$bucket['key']]->total ?? 0),
                'achats' => (int) ($parCle[$bucket['key']]->achats ?? 0),
            ],
            $periode['buckets']
        );
    }

    /**
     * Renouvellements constatés et abonnements arrivés à échéance sans suite.
     *
     * Un abonnement est considéré comme renouvelé lorsqu'une nouvelle fiche
     * existe pour la même association dans la période. Les types comptés sont
     * « renouvellement », « montee » et « descente » : une montée ou un
     * changement de formule ne doit pas être compté comme une perte. La
     * première souscription n'est pas un renouvellement.
     *
     * @param  array<string,mixed>  $periode
     * @return array{renouvellements:int,montees:int,non_renouvellements:int,taux_renouvellement:float}
     */
    public function renouvellements(array $periode): array
    {
        $debut = $periode['start']->toDateString();
        $fin = $periode['end']->toDateString();

        $typesRenouvellement = ['renouvellement', 'montee', 'descente'];

        $renouvellements = AssociationAbonnement::query()
            ->whereIn('type_changement', $typesRenouvellement)
            ->whereNotNull('date_debut')
            ->whereBetween('date_debut', [$debut, $fin])
            ->count();

        $montees = AssociationAbonnement::query()
            ->where('type_changement', 'montee')
            ->whereNotNull('date_debut')
            ->whereBetween('date_debut', [$debut, $fin])
            ->count();

        $nonRenouvellements = AssociationAbonnement::query()
            ->whereNotNull('date_fin')
            ->whereBetween('date_fin', [$debut, $fin])
            ->where(function ($query) {
                $query->where('statut', 'expire')
                    ->orWhere('date_fin', '<', Carbon::today()->toDateString());
            })
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('association_abonnements as suite')
                    ->whereColumn('suite.association_id', 'association_abonnements.association_id')
                    ->whereColumn('suite.id', '>', 'association_abonnements.id');
            })
            ->count();

        $total = $renouvellements + $nonRenouvellements;

        return [
            'renouvellements' => (int) $renouvellements,
            'montees' => (int) $montees,
            'non_renouvellements' => (int) $nonRenouvellements,
            'taux_renouvellement' => $total > 0 ? round(($renouvellements / $total) * 100, 1) : 0.0,
        ];
    }
}
