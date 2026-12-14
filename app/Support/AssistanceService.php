<?php

namespace App\Support;

use App\Models\Users;
use App\Notifications\DemandeAssistanceNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Modules\Administration\Models\Notification;
use Modules\Association\Models\Association;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\AutorisationAssistance;
use Modules\Association\Models\DemandeAssistance;
use Modules\Association\Models\ParametrePlateforme;

/**
 * Centralise le flux de consentement du mode assistance Super Administrateur.
 *
 * Une demande doit être acceptée par l'association avant toute création
 * d'autorisation temporaire. L'autorisation porte le type d'assistance
 * (lecture seule ou complète) et une date d'expiration.
 */
class AssistanceService
{
    /**
     * Administrateur principal de l'association : premier administrateur actif
     * (compte non supprimé), sinon premier utilisateur de l'association.
     */
    public function administrateurPrincipal(int $associationId): ?Users
    {
        $base = Users::withoutGlobalScopes()
            ->where('association_id', $associationId)
            ->whereNull('deleted_at');

        $admin = (clone $base)
            ->where(function ($query) {
                $query->where('role', 'administrateur')
                    ->orWhereHas('roleModel', function ($roleQuery) {
                        $roleQuery->withoutGlobalScopes()->where('nom', 'administrateur');
                    });
            })
            ->orderBy('id')
            ->first();

        return $admin ?: (clone $base)->orderBy('id')->first();
    }

    public function creerDemande(
        Association $association,
        Users $superAdmin,
        string $motif,
        string $typeAssistance,
    ): DemandeAssistance {
        $demande = DemandeAssistance::withoutGlobalScopes()->create([
            'association_id' => $association->id,
            'super_admin_id' => $superAdmin->id,
            'motif' => $motif,
            'type_assistance' => $typeAssistance,
            'statut' => DemandeAssistance::STATUT_EN_ATTENTE,
            'date_demande' => now(),
        ]);

        $this->journaliser(
            'assistance_demande',
            $demande->id,
            $association->id,
            $superAdmin->id,
            [
                'demande_assistance_id' => $demande->id,
                'association_id' => $association->id,
                'association_nom' => $association->nom,
                'super_admin_id' => $superAdmin->id,
                'super_admin_nom' => $superAdmin->name,
                'motif' => $motif,
                'type_assistance' => $typeAssistance,
                'statut' => $demande->statut,
                'horodatage' => now()->toIso8601String(),
            ],
        );

        $admin = $this->administrateurPrincipal($association->id);

        $this->notifierAssociation(
            $association->id,
            $admin?->id,
            'demande_assistance_creee',
            "Demande d'accès à votre association",
            sprintf(
                '%s souhaite accéder à votre association (%s) pour le motif suivant : %s. Connectez-vous pour accepter ou refuser la demande.',
                $superAdmin->name,
                $demande->libelleType(),
                $motif,
            ),
        );

        if ($admin?->email) {
            try {
                $admin->notify(new DemandeAssistanceNotification($demande));
            } catch (\Throwable $e) {
                Log::warning('Envoi email demande assistance impossible', [
                    'demande_id' => $demande->id,
                    'email' => $admin->email,
                    'erreur' => $e->getMessage(),
                ]);
            }
        }

        return $demande;
    }

    /**
     * Accepter ou refuser une demande.
     *
     * @return array{ok: bool, message: string, autorisation?: AutorisationAssistance}
     */
    public function repondre(
        DemandeAssistance $demande,
        Users $repondeur,
        bool $accepter,
        ?string $commentaire = null,
    ): array {
        if (! $demande->estEnAttente()) {
            return ['ok' => false, 'message' => 'Cette demande a déjà été traitée.'];
        }

        if ((int) $demande->association_id !== (int) $repondeur->association_id) {
            return ['ok' => false, 'message' => "Vous ne pouvez pas répondre à une demande d'une autre association."];
        }

        if (! $repondeur->isAssociationAdmin()) {
            return ['ok' => false, 'message' => "Seul un administrateur de l'association peut répondre à cette demande."];
        }

        $demande->update([
            'statut' => $accepter
                ? DemandeAssistance::STATUT_ACCEPTEE
                : DemandeAssistance::STATUT_REFUSEE,
            'date_reponse' => now(),
            'repondu_par' => $repondeur->id,
            'commentaire_reponse' => $commentaire,
        ]);

        $this->journaliser(
            $accepter ? 'assistance_acceptation' : 'assistance_refus',
            $demande->id,
            $demande->association_id,
            $repondeur->id,
            [
                'demande_assistance_id' => $demande->id,
                'association_id' => $demande->association_id,
                'super_admin_id' => $demande->super_admin_id,
                'repondu_par' => $repondeur->id,
                'repondeur_nom' => $repondeur->name,
                'type_assistance' => $demande->type_assistance,
                'statut' => $demande->statut,
                'commentaire' => $commentaire,
                'horodatage' => now()->toIso8601String(),
            ],
        );

        if (! $accepter) {
            $this->notifierSuperAdmin(
                $demande->super_admin_id,
                'demande_assistance_refusee',
                "Demande d'accès refusée",
                sprintf(
                    "%s a refusé votre demande d'accès (%s).%s",
                    $repondeur->name,
                    $demande->libelleType(),
                    $commentaire ? " Motif : {$commentaire}" : '',
                ),
            );

            return ['ok' => true, 'message' => "La demande d'assistance a été refusée."];
        }

        $duree = ParametrePlateforme::dureeAssistanceHeures();

        $autorisation = AutorisationAssistance::withoutGlobalScopes()->create([
            'demande_assistance_id' => $demande->id,
            'association_id' => $demande->association_id,
            'super_admin_id' => $demande->super_admin_id,
            'type_assistance' => $demande->type_assistance,
            'date_autorisation' => now(),
            'date_expiration' => now()->addHours($duree),
            'statut' => AutorisationAssistance::STATUT_ACTIVE,
        ]);

        $this->notifierSuperAdmin(
            $demande->super_admin_id,
            'demande_assistance_acceptee',
            "Demande d'accès acceptée",
            sprintf(
                "%s a accepté votre demande d'assistance (%s). Autorisation valable %d heure(s), jusqu'au %s. Vous pouvez maintenant entrer en mode assistance.",
                $repondeur->name,
                $demande->libelleType(),
                $duree,
                $autorisation->date_expiration?->format('d/m/Y H:i'),
            ),
        );

        $this->notifierAssociation(
            $demande->association_id,
            $repondeur->id,
            'demande_assistance_acceptee',
            "Demande d'accès acceptée",
            sprintf(
                "Vous avez accepté la demande d'accès de %s. L'autorisation temporaire (%s) expire le %s.",
                $demande->superAdmin?->name ?? 'un Super Administrateur',
                $demande->libelleType(),
                $autorisation->date_expiration?->format('d/m/Y H:i'),
            ),
        );

        return [
            'ok' => true,
            'message' => 'Demande acceptée. Une autorisation temporaire a été créée.',
            'autorisation' => $autorisation,
        ];
    }

    public function autorisationValide(?int $autorisationId, ?int $associationId = null): ?AutorisationAssistance
    {
        if (! $autorisationId) {
            return null;
        }

        $autorisation = AutorisationAssistance::withoutGlobalScopes()->find($autorisationId);

        if (! $autorisation) {
            return null;
        }

        if ($associationId !== null && (int) $autorisation->association_id !== $associationId) {
            return null;
        }

        // Une autorisation déjà consommée par une sortie explicite ne peut
        // plus être réutilisée, même si son ancien statut est resté "active".
        if ($autorisation->date_fin_utilisation !== null) {
            if ($autorisation->statut === AutorisationAssistance::STATUT_ACTIVE) {
                $autorisation->update(['statut' => AutorisationAssistance::STATUT_TERMINEE]);
            }

            return null;
        }

        if (! $autorisation->estActive()) {
            if ($autorisation->statut === AutorisationAssistance::STATUT_ACTIVE) {
                $this->expirer($autorisation);
            }

            return null;
        }

        return $autorisation;
    }

    /**
     * Révoquer / expirer une autorisation et prévenir les deux parties.
     */
    public function expirer(
        AutorisationAssistance $autorisation,
        string $statut = AutorisationAssistance::STATUT_EXPIREE,
        ?int $par = null,
    ): bool {
        if ($autorisation->statut !== AutorisationAssistance::STATUT_ACTIVE) {
            return false;
        }

        $autorisation->update([
            'statut' => $statut,
            'date_revocation' => now(),
            'revoque_par' => $par,
        ]);

        $this->journaliser(
            $statut === AutorisationAssistance::STATUT_EXPIREE
                ? 'assistance_expiration'
                : 'assistance_revocation',
            $autorisation->id,
            $autorisation->association_id,
            $par ?? $autorisation->super_admin_id,
            [
                'autorisation_assistance_id' => $autorisation->id,
                'association_id' => $autorisation->association_id,
                'super_admin_id' => $autorisation->super_admin_id,
                'type_assistance' => $autorisation->type_assistance,
                'statut' => $statut,
                'date_expiration' => $autorisation->date_expiration?->toIso8601String(),
                'horodatage' => now()->toIso8601String(),
            ],
        );

        $message = $statut === AutorisationAssistance::STATUT_EXPIREE
            ? "L'autorisation d'assistance a expiré."
            : "L'autorisation d'assistance a été révoquée.";

        $this->notifierAssociation(
            $autorisation->association_id,
            null,
            'assistance_expiration',
            "Fin de l'assistance Super Administrateur",
            sprintf(
                "%s Le Super Administrateur %s n'a plus accès à votre association.",
                $message,
                $autorisation->superAdmin?->name ?? '',
            ),
        );

        $this->notifierSuperAdmin(
            $autorisation->super_admin_id,
            'assistance_expiration',
            "Fin de l'assistance",
            sprintf("%s L'accès à l'association %s est terminé.", $message, $autorisation->association?->nom ?? ''),
        );

        return true;
    }

    /**
     * Fermer toutes les autorisations arrivées à échéance.
     */
    public function expirerAutorisationsEchues(): int
    {
        $autorisations = AutorisationAssistance::withoutGlobalScopes()
            ->where('statut', AutorisationAssistance::STATUT_ACTIVE)
            ->whereNotNull('date_expiration')
            ->where('date_expiration', '<=', now())
            ->get();

        $nombre = 0;

        foreach ($autorisations as $autorisation) {
            if ($this->expirer($autorisation)) {
                $nombre++;
            }
        }

        return $nombre;
    }

    public function notifierAssociation(
        int $associationId,
        ?int $userId,
        string $type,
        string $titre,
        string $message,
    ): void {
        Notification::create([
            'association_id' => $associationId,
            'user_id' => $userId,
            'type' => $type,
            'titre' => $titre,
            'message' => $message,
            'lue' => false,
        ]);
    }

    public function notifierSuperAdmin(
        ?int $superAdminId,
        string $type,
        string $titre,
        string $message,
    ): void {
        Notification::create([
            'association_id' => null,
            'user_id' => $superAdminId,
            'type' => $type,
            'titre' => $titre,
            'message' => $message,
            'lue' => false,
        ]);
    }

    public function journaliser(
        string $action,
        ?int $modelId,
        ?int $associationId,
        ?int $userId,
        array $nouvellesValeurs = [],
        ?array $anciennesValeurs = null,
    ): void {
        AuditLog::create([
            'association_id' => $associationId,
            'user_id' => $userId,
            'action' => $action,
            'model_type' => 'Assistance',
            'model_id' => $modelId,
            'anciennes_valeurs' => $anciennesValeurs,
            'nouvelles_valeurs' => $nouvellesValeurs,
            'ip_address' => request()?->ip(),
        ]);
    }

    public function urlConsentement(DemandeAssistance $demande, ?string $decision = null): string
    {
        $parametres = ['demande' => $demande->id];

        if ($decision !== null) {
            $parametres['decision'] = $decision;
        }

        return URL::temporarySignedRoute(
            'assistance.consentement',
            now()->addDays(30),
            $parametres,
        );
    }

    public function urlReponse(DemandeAssistance $demande, string $decision): string
    {
        return URL::temporarySignedRoute(
            'assistance.repondre',
            now()->addDays(30),
            ['demande' => $demande->id, 'decision' => $decision],
        );
    }
}
