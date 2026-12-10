<?php

namespace App\Support;

use App\Models\Users;
use Illuminate\Support\Str;
use Modules\Association\Models\StatutMembre;
use Modules\Association\Models\StatutUser;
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

    public static function userCode(Users $user): string
    {
        if ($user->statut_id) {
            $statut = StatutUser::withoutGlobalScopes()->find($user->statut_id);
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
        if ($user->isSuperAdmin()) {
            return true;
        }

        return self::userCode($user) === self::ACTIF;
    }

    public static function isMemberAllowed(members $member): bool
    {
        return self::memberCode($member) === self::ACTIF;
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

        if (! $user->role_id) {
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
