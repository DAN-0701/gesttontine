<?php

namespace App\Support;

use App\Models\Users;
use Illuminate\Support\Facades\DB;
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
