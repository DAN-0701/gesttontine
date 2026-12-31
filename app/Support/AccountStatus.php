<?php

namespace App\Support;

use App\Models\Users;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Association\Models\StatutMembre;
use Modules\Association\Models\StatutUser;
use Modules\Gestionnaire\Models\Notification;
use Modules\Members\Models\members;

/**
 * Règles d'accès liées aux statuts des comptes.
 *
 * Membres : seuls les membres "actif" peuvent accéder à l'espace membre.
 * Utilisateurs : seuls les utilisateurs "actif" peuvent accéder aux pages protégées.
 * Les Super Administrateurs (association_id null) ne sont jamais bloqués par un statut.
 */
class AccountStatus
{
    public const ACTIF = 'actif';

    public const EN_ATTENTE = 'en_attente';

    public static function userCode(Users $user): string
    {
        $statutId = method_exists($user, 'effectiveStatutId') ? $user->effectiveStatutId() : $user->statut_id;
        if ($statutId) {
            $statut = StatutUser::withoutGlobalScopes()->find($statutId);
            if ($statut) {
                return self::normalize($statut->code_statut);
            }
        }

        return self::ACTIF;
    }

    public static function memberCode(members $member): string
    {
        if ($member->statut_id) {
            $statut = StatutMembre::withoutGlobalScopes()->find($member->statut_id);
            if ($statut) {
                return self::normalize($statut->code_statut);
            }
        }

        return self::normalize($member->statut ?: self::ACTIF);
    }

    public static function isUserAllowed(Users $user): bool
    {
        if ($user->deactivated_at !== null || $user->merged_into_id !== null) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        $code = self::userCode($user);
        if ($code === self::ACTIF) {
            return true;
        }

        // Un compte nouvellement créé ("en_attente") est autorisé à effectuer sa première connexion.
        return $code === self::EN_ATTENTE
            && ($user->last_login_at === null || (bool) $user->force_password_change);
    }

    public static function resolveUserStatutId(?int $associationId, string $code = self::ACTIF): ?int
    {
        $statut = StatutUser::withoutGlobalScopes()
            ->where('code_statut', $code)
            ->where('actif', true)
            ->where(function ($query) use ($associationId) {
                $query->whereNull('association_id');
                if ($associationId !== null) {
                    $query->orWhere('association_id', $associationId);
                }
            })
            ->orderByRaw('association_id IS NULL')
            ->first();

        if (! $statut && in_array($code, [self::ACTIF, self::EN_ATTENTE], true)) {
            $statut = StatutUser::withoutGlobalScopes()->create([
                'association_id' => null,
                'code_statut' => $code,
                'description_statut' => $code === self::EN_ATTENTE
                    ? 'En attente de première connexion'
                    : 'Utilisateur actif',
                'actif' => true,
                'est_defaut' => true,
            ]);
        }

        return $statut?->id;
    }

    public static function promotePendingUserToActive(Users $user): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }

        if (self::userCode($user) !== self::EN_ATTENTE) {
            return;
        }

        $actifStatutId = self::resolveUserStatutId($user->association_id, self::ACTIF);
        if ($actifStatutId) {
            $user->forceFill(['statut_id' => $actifStatutId])->save();
        }
    }

    public static function isMemberTemporarilyDisabled(members $member): bool
    {
        $code = self::memberCode($member);

        return $code === 'desactive' || str_contains($code, 'temporair') || str_contains($code, 'temp_');
    }

    public static function isMemberSuspended(members $member): bool
    {
        return str_contains(self::memberCode($member), 'suspend');
    }

    /**
     * Réactive automatiquement un membre dont la période de désactivation
     * temporaire a expiré, et notifie les utilisateurs habilités.
     */
    public static function checkAndAutoReactivateMember(members $member): bool
    {
        if (! self::isMemberTemporarilyDisabled($member) || ! $member->desactivation_fin) {
            return false;
        }

        if ($member->desactivation_fin->isFuture()) {
            return false;
        }

        $actifStatut = StatutMembre::withoutGlobalScopes()
            ->where('code_statut', self::ACTIF)
            ->where('actif', true)
            ->where(function ($q) use ($member) {
                $q->whereNull('association_id');
                if ($member->association_id !== null) {
                    $q->orWhere('association_id', $member->association_id);
                }
            })
            ->orderByRaw('association_id IS NULL')
            ->first();

        $member->forceFill([
            'statut' => 'actif',
            'statut_id' => $actifStatut?->id ?? $member->statut_id,
            'motif_suspension' => null,
            'desactivation_fin' => null,
            'statut_modifie_par' => null,
        ])->save();

        self::notifyMemberStatusManagers(
            $member,
            'Membre réactivé automatiquement',
            "La période de désactivation temporaire de {$member->prenom} {$member->nom} est terminée. Son compte est redevenu actif automatiquement."
        );

        return true;
    }

    public static function isMemberAllowed(members $member): bool
    {
        self::checkAndAutoReactivateMember($member);

        return self::memberCode($member) === self::ACTIF;
    }

    /**
     * Retourne un message d'erreur si les opérations financières du membre
     * doivent être bloquées (suspendu ou temporairement désactivé), sinon null.
     */
    public static function memberFinancialBlockMessage(members $member): ?string
    {
        self::checkAndAutoReactivateMember($member);

        if (self::isMemberSuspended($member)) {
            $motif = $member->motif_suspension ? " Motif : {$member->motif_suspension}." : '';

            return "Opérations financières bloquées : le membre {$member->prenom} {$member->nom} est actuellement suspendu.{$motif}";
        }

        if (self::isMemberTemporarilyDisabled($member)) {
            $fin = $member->desactivation_fin ? ' jusqu’au '.$member->desactivation_fin->format('d/m/Y à H:i') : '';

            return "Opérations financières bloquées : le membre {$member->prenom} {$member->nom} est temporairement désactivé{$fin}.";
        }

        return null;
    }

    /**
     * Notifie tous les utilisateurs de l'association habilités à modifier
     * le statut des membres.
     */
    public static function notifyMemberStatusManagers(members $member, string $titre, string $message): void
    {
        if (! $member->association_id) {
            return;
        }

        $users = Users::withoutGlobalScopes()
            ->where('association_id', $member->association_id)
            ->get();

        foreach ($users as $user) {
            $canManage = $user->isGestionnaire()
                || $user->hasPermission('modifier_membre')
                || $user->hasPermission('voir_membres');

            if ($canManage) {
                Notification::create([
                    'association_id' => $member->association_id,
                    'user_id' => $user->id,
                    'type' => 'statut_membre',
                    'titre' => $titre,
                    'message' => $message,
                    'lue' => false,
                ]);
            }
        }
    }

    public static function memberSuspendedDenialMessage(members $member): string
    {
        if (self::isMemberSuspended($member)) {
            $motif = $member->motif_suspension ? " Motif : {$member->motif_suspension}." : '';

            return "Votre compte membre est suspendu dans cette association.{$motif} Veuillez contacter le gestionnaire pour demander sa réactivation.";
        }

        if (self::isMemberTemporarilyDisabled($member)) {
            $fin = $member->desactivation_fin ? ' jusqu’au '.$member->desactivation_fin->format('d/m/Y à H:i') : '';

            return "Votre compte membre est temporairement désactivé dans cette association{$fin}.";
        }

        return self::denialMessage();
    }

    /**
     * Vérifie que le rôle dynamique de l'utilisateur n'est pas suspendu.
     * Les utilisateurs sans rôle dynamique (rôle historique codé en dur) et
     * les Super Administrateurs ne sont jamais bloqués par cette règle.
     */
    public static function isRoleAllowed(Users $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        $roleId = $user->role_id;
        if ($user->association_id !== null && $user->estDansAssociationSecondaire()) {
            $roleId = DB::table('user_association_memberships')
                ->where('user_id', $user->id)
                ->where('association_id', $user->effectiveAssociationId())
                ->where('actif', true)
                ->value('role_id');
        }

        if (! $roleId) {
            return true;
        }

        return $user->effectiveRole() !== null;
    }

    public static function isAssociationSuspended($association): bool
    {
        return $association !== null && $association->statut === 'suspendue';
    }

    public static function denialMessage(): string
    {
        return "Votre compte n'est pas actif. Contactez l'administrateur de votre association.";
    }

    public static function suspendedMessage(): string
    {
        return "L'accès pour cette association est temporairement suspendu. Veuillez contacter l'administration.";
    }

    public static function roleSuspendedMessage(): string
    {
        return "Votre rôle est suspendu. Contactez l'administrateur de votre association pour le réactiver.";
    }

    public static function normalize(?string $code): string
    {
        return Str::lower(Str::ascii(trim((string) $code)));
    }
}
