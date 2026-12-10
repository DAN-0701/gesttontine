<?php

namespace Modules\Abonnement\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Modules\Abonnement\Models\AssociationAbonnement;
use Modules\Abonnement\Services\AbonnementNotificationService;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\Association;

/**
 * Vérifie quotidiennement les abonnements des associations :
 * - rappels à 30, 15, 7 et 1 jour(s) avant l'expiration ;
 * - expiration et suspension de l'association concernée.
 */
class VerifierAbonnementsCommand extends Command
{
    protected $signature = 'abonnements:verifier';

    protected $description = 'Envoie les rappels d\'expiration et suspend les associations dont l\'abonnement est échu';

    public function handle(): int
    {
        $today = Carbon::today();
        $rappels = 0;
        $suspendues = 0;

        $abonnements = AssociationAbonnement::with(['association', 'abonnement'])
            ->where('statut', 'actif')
            ->get();

        foreach ($abonnements as $abo) {
            if (! $abo->association) {
                continue;
            }

            $joursRestants = (int) round($today->diffInDays($abo->date_fin, false));

            // Abonnement arrivé à échéance : on le clôture et on suspend l'association
            if ($joursRestants < 0 || $abo->date_fin->lt($today)) {
                $abo->update(['statut' => 'expire']);
                $suspendues += $this->suspendreAssociationSiNecessaire($abo->association);
                continue;
            }

            if (! in_array($joursRestants, [30, 15, 7, 1], true)) {
                continue;
            }

            $typeRappel = "abonnement_expiration_{$joursRestants}j_{$abo->id}";
            if (AbonnementNotificationService::rappelExiste($abo->association_id, $typeRappel)) {
                continue;
            }

            $nomFormule = $abo->abonnement?->nom ?? 'votre formule';
            $echeance = $abo->date_fin->format('d/m/Y');

            AbonnementNotificationService::notifier(
                $abo->association,
                $typeRappel,
                "Abonnement {$nomFormule} : expiration dans {$joursRestants} jour(s)",
                "Votre abonnement {$nomFormule} expire le {$echeance}. Pensez à le renouveler pour éviter la suspension de l'accès à votre association."
            );

            $rappels++;
        }

        $this->info("Rappels d'abonnement envoyés : {$rappels}");
        $this->info("Associations suspendues pour abonnement échu : {$suspendues}");

        return self::SUCCESS;
    }

    /**
     * Suspend l'association uniquement si aucun abonnement actif n'est encore valide.
     */
    private function suspendreAssociationSiNecessaire(Association $association): int
    {
        $aUnAbonnementValide = AssociationAbonnement::where('association_id', $association->id)
            ->where('statut', 'actif')
            ->whereDate('date_fin', '>=', Carbon::today()->toDateString())
            ->exists();

        if ($aUnAbonnementValide || $association->statut === 'suspendue') {
            return 0;
        }

        $ancienStatut = $association->statut;
        $association->update(['statut' => 'suspendue']);

        AuditLog::create([
            'association_id'    => $association->id,
            'action'            => 'suspension_abonnement',
            'model_type'        => 'Association',
            'model_id'          => $association->id,
            'anciennes_valeurs' => ['statut' => $ancienStatut],
            'nouvelles_valeurs' => ['statut' => 'suspendue', 'motif' => 'abonnement_expire'],
        ]);

        AbonnementNotificationService::notifier(
            $association,
            'suspension_abonnement',
            'Abonnement expiré : accès suspendu',
            "L'abonnement de votre association a expiré. L'accès est suspendu, mais vos données sont conservées. Renouvelez votre abonnement pour rétablir l'accès."
        );

        return 1;
    }
}
