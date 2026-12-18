<?php

namespace Modules\Cotisation\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cotisation\Models\Paiements;
use Modules\Cycle\Models\Tours;

/**
 * Statistiques de cotisations d'une association.
 *
 * Le périmètre association est appliqué explicitement dans chaque requête :
 * les tests (CLI) et les contextes sans utilisateur ne bénéficient pas du
 * global scope BelongsToAssociation.
 */
class StatistiquesCotisationService
{
    /**
     * @param  array<string,mixed>  $filtres
     * @return array{tour_id:?int,periode:string,date_debut:?string,date_fin:?string}
     */
    public function resoudreFiltres(array $filtres): array
    {
        $tourBrut = filter_var($filtres['tour_id'] ?? null, FILTER_VALIDATE_INT);
        $tourId = $tourBrut !== false && $tourBrut > 0 ? (int) $tourBrut : null;

        $periode = in_array($filtres['periode'] ?? null, ['toutes', 'personnalise'], true)
            ? (string) $filtres['periode']
            : 'toutes';

        $debut = $this->dateValide((string) ($filtres['date_debut'] ?? ''));
        $fin = $this->dateValide((string) ($filtres['date_fin'] ?? ''));

        if (! $debut || ! $fin) {
            $periode = 'toutes';
            $debut = null;
            $fin = null;
        } elseif ($debut->greaterThan($fin)) {
            [$debut, $fin] = [$fin, $debut];
        }

        return [
            'tour_id' => $tourId,
            'periode' => $periode,
            'date_debut' => $debut?->toDateString(),
            'date_fin' => $fin?->toDateString(),
        ];
    }

    /**
     * @return array<int,array{id:int,numero:int,statut:string}>
     */
    public function toursDisponibles(int $associationId, ?int $cycleId): array
    {
        if ($associationId <= 0 || ! $cycleId) {
            return [];
        }

        return Tours::query()
            ->where('tours.association_id', $associationId)
            ->where('tours.cycle_id', $cycleId)
            ->orderBy('tours.numero')
            ->get(['tours.id', 'tours.numero', 'tours.statut'])
            ->map(fn (Tours $tour) => [
                'id' => (int) $tour->id,
                'numero' => (int) $tour->numero,
                'statut' => (string) $tour->statut,
            ])
            ->all();
    }

    /**
     * Cotisations attendues (échéance des tours) et collectées (paiements
     * validés) pour chaque tour du cycle observé.
     *
     * Le montant collecté vient des paiements non annulés : les prélèvements
     * sur caution n'y figurent pas et ne sont donc pas comptés deux fois.
     *
     * @param  array<string,mixed>  $filtres
     * @return array<int,array{tour_id:int,numero:int,label:string,attendu:float,collecte:float}>
     */
    public function parTour(int $associationId, ?int $cycleId, array $filtres): array
    {
        if ($associationId <= 0 || ! $cycleId) {
            return [];
        }

        $tours = $this->toursQuery($associationId, $cycleId, $filtres)
            ->orderBy('tours.numero')
            ->get(['tours.id', 'tours.numero']);

        if ($tours->isEmpty()) {
            return [];
        }

        $tourIds = $tours->pluck('id')->all();

        $attenduParTour = Cotisation::query()
            ->where('cotisations.association_id', $associationId)
            ->whereIn('cotisations.tour_id', $tourIds)
            ->selectRaw('cotisations.tour_id as tour_id, sum(cotisations.montant_attendu) as total')
            ->groupBy('cotisations.tour_id')
            ->pluck('total', 'tour_id')
            ->all();

        $collecteParTour = $this->paiementsQuery($associationId, $cycleId, $filtres)
            ->selectRaw('cotisations.tour_id as tour_id, sum(paiements.montant) as total')
            ->groupBy('cotisations.tour_id')
            ->pluck('total', 'tour_id')
            ->all();

        return $tours
            ->map(fn (Tours $tour) => [
                'tour_id' => (int) $tour->id,
                'numero' => (int) $tour->numero,
                'label' => 'Tour '.$tour->numero,
                'attendu' => (float) ($attenduParTour[$tour->id] ?? 0),
                'collecte' => (float) ($collecteParTour[$tour->id] ?? 0),
            ])
            ->all();
    }

    /**
     * Répartition des encaissements par mode de paiement.
     *
     * @param  array<string,mixed>  $filtres
     * @return array<int,array{mode:string,total:float,paiements:int}>
     */
    public function repartitionModes(int $associationId, ?int $cycleId, array $filtres): array
    {
        if ($associationId <= 0 || ! $cycleId) {
            return [];
        }

        $modeExpression = "COALESCE(NULLIF(TRIM(paiements.mode), ''), 'Non précisé')";

        return $this->paiementsQuery($associationId, $cycleId, $filtres)
            ->selectRaw("{$modeExpression} as mode, sum(paiements.montant) as total, count(*) as paiements")
            ->groupBy(DB::raw($modeExpression))
            ->orderByDesc('total')
            ->orderBy('mode')
            ->get()
            ->map(fn ($row) => [
                'mode' => (string) $row->mode,
                'total' => (float) $row->total,
                'paiements' => (int) $row->paiements,
            ])
            ->all();
    }

    /**
     * @param  array<string,mixed>  $filtres
     */
    private function toursQuery(int $associationId, ?int $cycleId, array $filtres): Builder
    {
        $query = Tours::query()
            ->where('tours.association_id', $associationId)
            ->where('tours.cycle_id', $cycleId);

        if (! empty($filtres['tour_id'])) {
            $query->where('tours.id', (int) $filtres['tour_id']);
        }

        if (($filtres['periode'] ?? 'toutes') === 'personnalise') {
            $query->whereBetween(
                DB::raw('COALESCE(tours.date_prevue, tours.date_echeance)'),
                [$filtres['date_debut'], $filtres['date_fin'].' 23:59:59']
            );
        }

        return $query;
    }

    /**
     * @param  array<string,mixed>  $filtres
     */
    private function paiementsQuery(int $associationId, ?int $cycleId, array $filtres): Builder
    {
        $query = Paiements::query()
            ->join('cotisations', 'cotisations.id', '=', 'paiements.cotisation_id')
            ->join('tours', 'tours.id', '=', 'cotisations.tour_id')
            ->where('paiements.association_id', $associationId)
            ->where('cotisations.association_id', $associationId)
            ->where('tours.association_id', $associationId)
            ->where('paiements.annule', false);

        if ($cycleId) {
            $query->where('tours.cycle_id', $cycleId);
        }

        if (! empty($filtres['tour_id'])) {
            $query->where('tours.id', (int) $filtres['tour_id']);
        }

        if (($filtres['periode'] ?? 'toutes') === 'personnalise') {
            $query->whereBetween('paiements.date_paiement', [
                $filtres['date_debut'],
                $filtres['date_fin'].' 23:59:59',
            ]);
        }

        return $query;
    }

    private function dateValide(string $valeur): ?Carbon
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
}
