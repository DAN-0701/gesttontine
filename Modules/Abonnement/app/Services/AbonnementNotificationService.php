<?php

namespace Modules\Abonnement\Services;

use App\Models\Users;
use App\Support\AccountStatus;
use Modules\Administration\Models\Notification;
use Modules\Association\Models\Association;

/**
 * Notifications liées aux abonnements des associations.
 *
 * Les rappels sont envoyés à l'administrateur principal et aux utilisateurs
 * autorisés à gérer l'association (gestionnaires et trésoriers actifs).
 */
class AbonnementNotificationService
{
    private const ROLES_AUTORISES = ['administrateur', 'gestionnaire', 'tresorier'];

    /**
     * Utilisateurs actifs de l'association habilités à suivre l'abonnement.
     *
     * @return \Illuminate\Support\Collection<int, Users>
     */
    public static function destinataires(int $associationId)
    {
        return Users::withoutGlobalScopes()
            ->where('association_id', $associationId)
            ->whereNull('deleted_at')
            ->get()
            ->filter(function (Users $user) {
                if (! AccountStatus::isUserAllowed($user)) {
                    return false;
                }

                if ($user->isAssociationAdmin()) {
                    return true;
                }

                $role = $user->effectiveRole();

                return $role !== null
                    && in_array(strtolower((string) $role->nom), self::ROLES_AUTORISES, true);
            })
            ->values();
    }

    /**
     * Crée une notification pour chaque destinataire autorisé.
     *
     * @return int Nombre de notifications créées
     */
    public static function notifier(Association $association, string $type, string $titre, string $message): int
    {
        $destinataires = self::destinataires($association->id);

        foreach ($destinataires as $user) {
            Notification::create([
                'association_id' => $association->id,
                'user_id'        => $user->id,
                'type'           => $type,
                'titre'          => $titre,
                'message'        => $message,
                'lue'            => false,
            ]);
        }

        return $destinataires->count();
    }

    /**
     * Vérifie si un rappel identique a déjà été envoyé à cette association.
     */
    public static function rappelExiste(int $associationId, string $type): bool
    {
        return Notification::where('association_id', $associationId)
            ->where('type', $type)
            ->exists();
    }
}
