<?php

namespace Modules\Cotisation\Services;

use Illuminate\Support\Facades\DB;
use Modules\Administration\Models\Notification;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\Caution;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cotisation\Models\UtilisationCaution;

class CautionService
{
    /**
     * Utilise la caution d'un membre pour couvrir une cotisation impayée.
     *
     * @return array{ok:bool,message:string,montant_utilise?:float,solde_restant?:float}
     */
    public function utiliserPourCotisation(Cotisation $cotisation, ?int $userId = null, ?string $motif = null, ?string $ip = null): array
    {
        $cotisation->loadMissing(['tour.cycle.devise', 'membre']);
        $tour = $cotisation->tour;
        $cycle = $tour?->cycle;

        if (! $cycle || ! $tour) {
            return ['ok' => false, 'message' => 'Cycle ou tour introuvable pour cette cotisation.'];
        }

        $resteDu = max(0, (float) $cotisation->montant_attendu - (float) $cotisation->montant_paye);
        if ($resteDu <= 0 || in_array($cotisation->statut, ['payee', 'paye', 'couverte_par_caution'], true)) {
            return ['ok' => false, 'message' => 'Cette cotisation est déjà soldée.'];
        }

        $caution = Caution::withoutGlobalScopes()
            ->where('cycle_id', $cycle->id)
            ->where('member_id', $cotisation->membre_id)
            ->where('montant_restant', '>', 0)
            ->whereIn('statut', ['active', 'partiellement_utilisee'])
            ->first();

        if (! $caution) {
            return ['ok' => false, 'message' => 'Aucune caution disponible pour ce membre sur ce cycle.'];
        }

        $deviseSymbole = $cycle->devise_symbole
            ?: ($cycle->devise?->symbole ?: ($cycle->devise_code ?: ($cycle->devise?->code_devise ?: 'FCFA')));

        return DB::transaction(function () use ($cotisation, $tour, $cycle, $caution, $resteDu, $userId, $motif, $ip, $deviseSymbole) {
            $montantUtilise = min($resteDu, (float) $caution->montant_restant);
            $nouveauSoldeCaution = max(0, (float) $caution->montant_restant - $montantUtilise);

            $utilisation = UtilisationCaution::create([
                'association_id' => $cycle->association_id,
                'caution_id' => $caution->id,
                'cotisation_id' => $cotisation->id,
                'montant_utilise' => $montantUtilise,
                'motif' => $motif ?: "Couverture d'impayé au tour {$tour->numero}",
                'valide_par' => $userId,
                'date_utilisation' => now(),
            ]);

            $caution->update([
                'montant_restant' => $nouveauSoldeCaution,
                'statut' => $nouveauSoldeCaution <= 0 ? 'utilisee' : 'partiellement_utilisee',
            ]);

            $cotisation->montant_paye += $montantUtilise;
            $cotisation->statut = $cotisation->montant_paye >= $cotisation->montant_attendu
                ? 'couverte_par_caution'
                : 'partielle';
            $cotisation->save();

            $montantFmt = number_format($montantUtilise, 0, ',', ' ');
            $soldeFmt = number_format($nouveauSoldeCaution, 0, ',', ' ');

            Notification::create([
                'association_id' => $cycle->association_id,
                'member_id' => $cotisation->membre_id,
                'type' => 'utilisation_caution',
                'titre' => "Utilisation de caution - {$cycle->libelle} (Tour {$tour->numero})",
                'message' => "Votre cotisation du tour {$tour->numero} du cycle {$cycle->libelle} a été réglée par prélèvement sur votre caution. Montant utilisé : {$montantFmt} {$deviseSymbole}. Solde restant : {$soldeFmt} {$deviseSymbole}.",
                'cycle_id' => $cycle->id,
                'tour_id' => $tour->id,
                'lue' => false,
            ]);

            AuditLog::create([
                'association_id' => $cycle->association_id,
                'user_id' => $userId,
                'action' => 'utilisation_caution',
                'model_type' => 'UtilisationCaution',
                'model_id' => $utilisation->id,
                'nouvelles_valeurs' => [
                    'caution_id' => $caution->id,
                    'cotisation_id' => $cotisation->id,
                    'member_id' => $cotisation->membre_id,
                    'montant_utilise' => $montantUtilise,
                    'solde_restant' => $nouveauSoldeCaution,
                    'automatique' => $userId === null,
                ],
                'ip_address' => $ip,
            ]);

            return [
                'ok' => true,
                'message' => "Caution utilisée avec succès ({$montantFmt} {$deviseSymbole}). Solde restant : {$soldeFmt} {$deviseSymbole}.",
                'montant_utilise' => $montantUtilise,
                'solde_restant' => $nouveauSoldeCaution,
            ];
        });
    }
}
