<?php

namespace App\Models;

use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Association\Models\Association;
use Modules\Association\Models\Permission;
use Modules\Association\Models\Role;
use Modules\Association\Models\StatutUser;
use Modules\Association\Models\UserPermission;
use Modules\Cotisation\Models\Paiements;
use Modules\Cotisation\Models\Penalites;
use Modules\Cycle\Models\Cycle;

class Users extends Authenticatable
{
    use BelongsToAssociation, HasFactory, Notifiable, SoftDeletes;

    /**
     * Permissions plateforme sensibles qui ne doivent JAMAIS être héritées
     * automatiquement depuis le rôle platform_admin (même si présentes par
     * erreur dans roles_permissions). Elles exigent une attribution explicite
     * via user_permissions par le Super Administrateur.
     *
     * @var list<string>
     */
    public const NON_INHERITABLE_PLATFORM_PERMISSIONS = [
        'voir_administrateurs_plateforme',
        'creer_administrateur_plateforme',
        'modifier_administrateur_plateforme',
        'activer_desactiver_administrateur_plateforme',
        'gerer_permissions_administrateur_plateforme',
    ];

    protected $table = 'users';

    public $timestamps = true;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'association_id',
        'is_super_admin',
        'role_id',
        'statut_id',
        'name',
        'email',
        'password',
        'role',
        'force_password_change',
        'temporary_password_expires_at',
        'mfa_enabled',
        'mfa_code_hash',
        'mfa_expires_at',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'mfa_code_hash',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
            'force_password_change' => 'boolean',
            'temporary_password_expires_at' => 'datetime',
            'mfa_enabled' => 'boolean',
            'mfa_expires_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function association()
    {
        return $this->belongsTo(Association::class, 'association_id');
    }

    public function roleModel()
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function statutModel()
    {
        return $this->belongsTo(StatutUser::class, 'statut_id');
    }

    public function cycles()
    {
        return $this->hasMany(Cycle::class, 'createur_id');
    }

    public function paiements()
    {
        return $this->hasMany(Paiements::class, 'enregistre_par');
    }

    public function penalites()
    {
        return $this->hasMany(Penalites::class, 'traite_par');
    }

    public function userPermissions()
    {
        return $this->hasMany(UserPermission::class, 'user_id');
    }

    public function permissions()
    {
        return $this->belongsToMany(Permission::class, 'user_permissions', 'user_id', 'permission_id')
            ->withPivot('autorise')
            ->withTimestamps();
    }

    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_super_admin;
    }

    /**
     * Compte rattaché à l'entreprise (aucune association), sans privilege
     * implicite : Super Admin et Administrateur plateforme sont identifiés
     * respectivement par is_super_admin et par le rôle platform_admin.
     */
    public function isCompanyAccount(): bool
    {
        return $this->association_id === null;
    }

    public function isPlatformAdmin(): bool
    {
        if ($this->association_id !== null || $this->isSuperAdmin()) {
            return false;
        }

        if ($this->role_id) {
            $roleNom = Role::withoutGlobalScopes()
                ->whereKey($this->role_id)
                ->whereNull('association_id')
                ->where('statut', true)
                ->whereNull('deleted_at')
                ->value('nom');

            if ($roleNom !== null) {
                return strtolower((string) $roleNom) === 'platform_admin';
            }

            return false;
        }

        return strtolower((string) $this->role) === 'platform_admin';
    }

    /**
     * Gestionnaire d'association : successeur de l'ancien « Administrateur
     * d'association ». L'alias isAssociationAdmin() est conservé pour la
     * compatibilité des appels existants.
     */
    public function isGestionnaire(): bool
    {
        if ($this->association_id === null || $this->isSuperAdmin() || $this->isPlatformAdmin() || $this->estEnEspaceMembre()) {
            return false;
        }

        $role = $this->effectiveRole();
        if ($role !== null) {
            return in_array(strtolower($role->nom), ['gestionnaire', 'administrateur'], true);
        }

        if ($this->role_id || $this->estDansAssociationSecondaire()) {
            return false;
        }

        return in_array(strtolower((string) $this->role), ['gestionnaire', 'administrateur'], true);
    }

    /**
     * Indique si l'utilisateur positionné dans le contexte courant est en
     * train de consulter l'espace « Membre participant » plutôt que la gestion.
     */
    public function estEnEspaceMembre(): bool
    {
        $request = request();

        return app()->bound('session')
            && $request
            && $request->hasSession()
            && $request->session()->get('active_space') === 'membre';
    }

    /**
     * Indique si l'association active est une association secondaire de
     * rattachement (différente de l'association_id de base du compte).
     */
    public function estDansAssociationSecondaire(): bool
    {
        if ($this->association_id === null) {
            return false;
        }

        $activeAssociationId = $this->effectiveAssociationId();

        return $activeAssociationId !== null
            && $activeAssociationId !== (int) $this->association_id;
    }

    /**
     * Identifiant d'association réellement utilisé pour les opérations.
     *
     * Pour un utilisateur d'association, retourne son association_id.
     * Pour le Super Administrateur dans le module « Administration Association »,
     * retourne l'identifiant stocké en session (active_association_id) sans
     * jamais modifier son compte ni usurper d'identité.
     */
    public function effectiveAssociationId(): ?int
    {
        if ($this->association_id !== null) {
            $request = request();
            $canUseSession = app()->bound('session') && $request && $request->hasSession()
                && Auth::guard('web')->id() === $this->id
                && ! $this->estEnEspaceMembre();
            $sessionId = $canUseSession
                ? $request->session()->get('active_association_id')
                : null;

            if ($sessionId !== null && (int) $sessionId !== (int) $this->association_id) {
                $allowed = DB::table('user_association_memberships')
                    ->where('user_id', $this->id)
                    ->where('association_id', (int) $sessionId)
                    ->where('actif', true)
                    ->exists();

                if ($allowed) {
                    return (int) $sessionId;
                }
            }

            return (int) $this->association_id;
        }

        if (! $this->isSuperAdmin()
            && ! ($this->isPlatformAdmin() && (
                $this->hasPermission('administrer_associations_plateforme')
                || $this->hasPermission('gerer_associations_plateforme')
            ))
        ) {
            return null;
        }

        if (! app()->bound('session')) {
            return null;
        }

        $request = request();

        if (! $request || ! $request->hasSession()) {
            return null;
        }

        $assocId = $request->session()->get('active_association_id');

        return $assocId ? (int) $assocId : null;
    }

    /**
     * Indique si le Super Administrateur ou l'Administrateur plateforme
     * administre actuellement une association active.
     */
    public function isAdministeringAssociation(): bool
    {
        return ($this->isSuperAdmin() || $this->isPlatformAdmin()) && $this->effectiveAssociationId() !== null;
    }

    /**
     * Association active en session pour le Super Administrateur (ou null).
     */
    public function activeAssociation(): ?Association
    {
        $assocId = $this->effectiveAssociationId();

        return $assocId ? Association::find($assocId) : null;
    }

    /**
     * Rôle effectif de l'utilisateur.
     *
     * Règle de priorité : un rôle créé par l'association et portant le même nom
     * qu'un rôle global prend le dessus pour les utilisateurs de cette association.
     */
    public function effectiveRole(): ?Role
    {
        $activeAssociationId = $this->effectiveAssociationId();
        $roleId = $this->role_id;

        if ($this->estDansAssociationSecondaire()) {
            $membershipRoleId = DB::table('user_association_memberships')
                ->where('user_id', $this->id)
                ->where('association_id', $activeAssociationId)
                ->where('actif', true)
                ->value('role_id');

            $roleId = $membershipRoleId !== null ? (int) $membershipRoleId : null;
        }

        if (! $roleId) {
            return null;
        }

        $assigned = Role::withoutGlobalScopes()
            ->where('id', $roleId)
            ->whereNull('deleted_at')
            ->first();

        if (! $assigned) {
            return null;
        }

        // Un rôle de l'association portant le même nom que le rôle assigné
        // (généralement global) est prioritaire au sein de cette association.
        if ($activeAssociationId !== null) {
            $override = Role::withoutGlobalScopes()
                ->where('association_id', $activeAssociationId)
                ->where('nom', $assigned->nom)
                ->whereNull('deleted_at')
                ->where('statut', true)
                ->first();

            if ($override) {
                return $override;
            }
        }

        if ($assigned->association_id === null && $activeAssociationId !== null) {
            $associationStatus = DB::table('association_role_settings')
                ->where('association_id', $activeAssociationId)
                ->where('role_id', $assigned->id)
                ->value('actif');

            if ($associationStatus !== null && ! (bool) $associationStatus) {
                return null;
            }
        }

        if (! $assigned->statut) {
            return null;
        }

        return $assigned;
    }

    /**
     * Statut effectif de l'utilisateur dans l'association active.
     */
    public function effectiveStatutId(): ?int
    {
        if ($this->estDansAssociationSecondaire()) {
            $statutId = DB::table('user_association_memberships')
                ->where('user_id', $this->id)
                ->where('association_id', $this->effectiveAssociationId())
                ->where('actif', true)
                ->value('statut_id');

            return $statutId !== null
                ? (int) $statutId
                : ($this->statut_id !== null ? (int) $this->statut_id : null);
        }

        return $this->statut_id ? (int) $this->statut_id : null;
    }

    /**
     * Un Administrateur plateforme autorisé à administrer les associations
     * dispose des mêmes droits locaux qu'un Gestionnaire dans l'association
     * qu'il a explicitement sélectionnée. Hors de ce contexte, il ne reçoit
     * aucun droit associatif implicite.
     */
    public function peutAdministrerAssociationActive(): bool
    {
        return $this->isPlatformAdmin()
            && $this->effectiveAssociationId() !== null
            && ($this->hasPermission('administrer_associations_plateforme')
                || $this->hasPermission('gerer_associations_plateforme'));
    }

    public function isAssociationAdmin(): bool
    {
        return $this->isSuperAdmin()
            || $this->isGestionnaire()
            || $this->peutAdministrerAssociationActive();
    }

    public function isMfaMandatory(): bool
    {
        return $this->isSuperAdmin() || $this->isPlatformAdmin() || $this->isGestionnaire();
    }

    public function requiresMfa(): bool
    {
        return $this->isMfaMandatory() || (bool) $this->mfa_enabled;
    }

    /**
     * Vérifier si l'utilisateur possède une permission
     *
     * Règle de priorité (Option B) :
     * 1. Super Admin de la plateforme => toujours true
     * 2. Espace membre actif => toujours false
     * 3. Protection fondamentale : *_plateforme interdit hors compte entreprise
     * 4. Droit verrouillé par le superadministrateur (locked_by_superadmin) => sa valeur l'emporte toujours
     * 5. Gestionnaire d'association / Admin plateforme en contexte d'association active => true pour droits locaux
     * 6. Si une entrée existe dans 'user_permissions' => la valeur 'autorise' l'emporte (y compris un refus false)
     * 7. Héritage du rôle dynamique ('roles_permissions') :
     *    - Pour les *_plateforme d'un Administrateur plateforme : rôle global platform_admin uniquement
     *      (hors permissions NON_INHERITABLE_PLATFORM_PERMISSIONS, et indépendamment de active_association_id)
     *    - Pour les droits associatifs d'un compte entreprise : pas d'héritage automatique hors contexte actif
     *    - Pour les utilisateurs associatifs : rôle effectif + personnalisations d'association
     * 8. Droits par défaut basés sur l'ancien string 'role' pour rétrocompatibilité
     */
    public static function isPlatformPermissionName(string $permissionNom): bool
    {
        return str_ends_with($permissionNom, '_plateforme')
            || str_starts_with($permissionNom, 'plateforme.');
    }

    public function hasPermission(string $permissionNom): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($this->estEnEspaceMembre()) {
            return false;
        }

        $isPlatformPermission = self::isPlatformPermissionName($permissionNom);

        // Les permissions de niveau plateforme (*_plateforme) sont strictement
        // réservées aux comptes entreprise (Super Admin / Administrateur plateforme).
        // Aucun Gestionnaire ni autre rôle associatif ne peut jamais en disposer.
        if ($isPlatformPermission && ! $this->isPlatformAdmin()) {
            return false;
        }

        // On utilise withoutGlobalScopes() pour éviter l'interférence du scope
        // BelongsToAssociation qui peut empêcher de trouver les enregistrements.
        // Pour les permissions globales *_plateforme, le changement de
        // active_association_id ne doit jamais modifier le résultat.
        $activeAssociationId = $isPlatformPermission
            ? null
            : $this->effectiveAssociationId();

        $permissionIds = Permission::withoutGlobalScopes()
            ->where('nom', $permissionNom)
            ->where(function ($q) use ($activeAssociationId, $isPlatformPermission) {
                if ($isPlatformPermission) {
                    $q->whereNull('association_id');
                } else {
                    $q->where('association_id', $activeAssociationId)
                        ->orWhereNull('association_id');
                }
            })
            ->pluck('id')
            ->toArray();

        // 2. Un droit fixé par le superadministrateur ne peut être écrasé ni par
        // le rôle, ni par le contournement réservé à l'administrateur de l'association.
        if (! empty($permissionIds)) {
            $lockedOverride = UserPermission::withoutGlobalScopes()
                ->where('user_id', $this->id)
                ->whereIn('permission_id', $permissionIds)
                ->where('locked_by_superadmin', true)
                ->when($isPlatformPermission, fn ($query) => $query->whereNull('user_permissions.association_id'))
                ->when(! $isPlatformPermission && $activeAssociationId !== null, fn ($query) => $query->where(function ($q) use ($activeAssociationId) {
                    $q->whereNull('user_permissions.association_id')
                        ->orWhere('user_permissions.association_id', $activeAssociationId);
                }))
                ->first();

            if ($lockedOverride !== null) {
                return (bool) $lockedOverride->autorise;
            }
        }

        // 3. Recherche d'une permission personnalisée explicite (table user_permissions)
        // Pour un Administrateur plateforme, un refus explicite (autorise = false)
        // même non verrouillé doit toujours primer sur l'accès local implicite
        // du mode Administration Association.
        if (! empty($permissionIds) && ($this->isPlatformAdmin() || $isPlatformPermission)) {
            $explicitPlatformOverride = UserPermission::withoutGlobalScopes()
                ->where('user_id', $this->id)
                ->whereIn('permission_id', $permissionIds)
                ->when($isPlatformPermission, fn ($query) => $query->whereNull('user_permissions.association_id'))
                ->when(! $isPlatformPermission && $activeAssociationId !== null, fn ($query) => $query->where(function ($q) use ($activeAssociationId) {
                    $q->whereNull('user_permissions.association_id')
                        ->orWhere('user_permissions.association_id', $activeAssociationId);
                }))
                ->first();

            if ($explicitPlatformOverride !== null) {
                return (bool) $explicitPlatformOverride->autorise;
            }
        }

        // 4. Gestionnaire d'association (ancien administrateur), sauf droit verrouillé.
        // Un Administrateur plateforme administrant une association dispose des
        // mêmes droits locaux, sauf refus explicite vérifié juste au-dessus.
        if (! $isPlatformPermission
            && ($this->isGestionnaire() || $this->peutAdministrerAssociationActive())) {
            return true;
        }

        // 5. Recherche d'une permission personnalisée explicite (table user_permissions)
        // Un refus individuel (autorise = false) l'emporte toujours sur l'héritage du rôle.
        if (! empty($permissionIds)) {
            $customPermission = UserPermission::withoutGlobalScopes()
                ->where('user_id', $this->id)
                ->whereIn('permission_id', $permissionIds)
                ->when($isPlatformPermission, fn ($query) => $query->whereNull('user_permissions.association_id'))
                ->when(! $isPlatformPermission && $activeAssociationId !== null, fn ($query) => $query->where(function ($q) use ($activeAssociationId) {
                    $q->whereNull('user_permissions.association_id')
                        ->orWhere('user_permissions.association_id', $activeAssociationId);
                }))
                ->first();

            if ($customPermission !== null) {
                return (bool) $customPermission->autorise;
            }
        }

        // 5. Vérification via le rôle dynamique (table roles_permissions)
        // OPTION B pour l'Administrateur plateforme :
        // - Il hérite des permissions *_plateforme attachées au rôle global platform_admin,
        //   à l'exception stricte des permissions sensibles réservées à la délégation explicite.
        // - Il n'hérite jamais automatiquement des permissions associatives ordinaires
        //   hors contexte d'administration d'une association.
        if ($isPlatformPermission) {
            if (in_array($permissionNom, self::NON_INHERITABLE_PLATFORM_PERMISSIONS, true)) {
                return false;
            }

            $globalPlatformRole = $this->globalPlatformRole();
            if (! $globalPlatformRole || empty($permissionIds)) {
                return false;
            }

            return DB::table('roles_permissions')
                ->where('role_id', $globalPlatformRole->id)
                ->whereIn('permission_id', $permissionIds)
                ->exists();
        }

        if ($this->isPlatformAdmin()) {
            return false;
        }

        $effectiveRole = $this->effectiveRole();
        if ($effectiveRole) {
            if ($effectiveRole->association_id === null && $activeAssociationId !== null) {
                $roleSettings = DB::table('association_role_settings')
                    ->where('association_id', $activeAssociationId)
                    ->where('role_id', $effectiveRole->id)
                    ->first();

                if ($roleSettings && $roleSettings->permissions_customized) {
                    return ! empty($permissionIds) && DB::table('association_role_permissions')
                        ->where('association_id', $activeAssociationId)
                        ->where('role_id', $effectiveRole->id)
                        ->whereIn('permission_id', $permissionIds)
                        ->exists();
                }
            }

            $hasRolePerm = Role::withoutGlobalScopes()
                ->where('id', $effectiveRole->id)
                ->whereHas('permissions', fn ($q) => $q->withoutGlobalScopes()->where('nom', $permissionNom))
                ->exists();
            if ($hasRolePerm) {
                return true;
            }
        }

        // 6. Rétro-compatibilité avec les rôles codés en dur (association de base uniquement)
        if ($this->estDansAssociationSecondaire()) {
            return false;
        }

        return match ($this->role) {
            'responsable_operations', 'gestionnaire' => match ($permissionNom) {
                'creer_membre', 'modifier_membre', 'supprimer_membre',
                'creer_cycle', 'demarrer_cycle', 'cloturer_cycle', 'cloturer_tour',
                'annuler_penalite', 'annuler_paiement',
                'creer_utilisateur', 'changer_beneficiaire',
                'consulter_moyens_paiement',
                'penalite.consulter',
                'voir_membres', 'voir_cycles', 'voir_cotisations', 'voir_utilisateurs',
                'consulter' => true,
                default => false,
            },
            'tresorier' => match ($permissionNom) {
                'enregistrer_paiement', 'enregistrer_paiement_manuel', 'corriger_paiement',
                'payer_penalite', 'utiliser_caution',
                'penalite.consulter', 'penalite.appliquer', 'penalite.annuler',
                'consulter_moyens_paiement',
                'voir_membres', 'voir_cycles', 'voir_cotisations',
                'consulter' => true,
                default => false,
            },
            default => false,
        };
    }

    /**
     * Rôle global platform_admin actif (association_id IS NULL), indépendant
     * de l'association active sélectionnée en session.
     */
    public function globalPlatformRole(): ?Role
    {
        if (! $this->isPlatformAdmin()) {
            return null;
        }

        if ($this->role_id) {
            $role = Role::withoutGlobalScopes()
                ->whereKey($this->role_id)
                ->whereNull('association_id')
                ->where('statut', true)
                ->whereNull('deleted_at')
                ->first();

            if ($role && strtolower($role->nom) === 'platform_admin') {
                return $role;
            }

            return null;
        }

        return Role::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('nom', 'platform_admin')
            ->where('statut', true)
            ->whereNull('deleted_at')
            ->first();
    }

    /**
     * Première page accessible à l'utilisateur après connexion.
     *
     * L'administrateur de l'association voit le tableau de bord ; un rôle
     * limité (par exemple un auditeur sans droit cycle) est redirigé vers
     * le premier écran qu'il est autorisé à consulter.
     */
    public function homePath(): string
    {
        if ($this->isSuperAdmin()) {
            return '/super-admin/dashboard';
        }

        if ($this->isPlatformAdmin()) {
            $platformCandidates = [
                'consulter_statistiques_plateforme' => '/super-admin/dashboard',
                'gerer_associations_plateforme' => '/super-admin/associations',
                'gerer_abonnements_plateforme' => '/super-admin/abonnements',
                'gerer_comptes_plateforme' => '/super-admin/utilisateurs',
                'gerer_roles_plateforme' => '/super-admin/roles',
                'consulter_audit_plateforme' => '/super-admin/audit-logs',
                'administrer_associations_plateforme' => '/super-admin/administration-association',
                'voir_administrateurs_plateforme' => '/super-admin/platform-admins',
                'creer_administrateur_plateforme' => '/super-admin/platform-admins',
                'modifier_administrateur_plateforme' => '/super-admin/platform-admins',
                'activer_desactiver_administrateur_plateforme' => '/super-admin/platform-admins',
                'gerer_permissions_administrateur_plateforme' => '/super-admin/platform-admins',
            ];

            foreach ($platformCandidates as $permission => $path) {
                if ($this->hasPermission($permission)) {
                    return $path;
                }
            }

            return '/profil';
        }

        if ($this->estEnEspaceMembre()) {
            return '/membre/dashboard';
        }

        if ($this->force_password_change) {
            return '/mot-de-passe-obligatoire';
        }

        if ($this->isAssociationAdmin()) {
            return '/dashboard';
        }

        $candidates = [
            'voir_cycles' => '/cycles',
            'voir_membres' => '/membres',
            'voir_cotisations' => '/cotisations',
            'penalite.consulter' => '/penalites',
            'voir_utilisateurs' => '/utilisateurs',
            'voir_abonnement' => '/mon-abonnement',
            'voir_moyens_paiement' => '/administration/moyens-paiement',
        ];

        foreach ($candidates as $permission => $path) {
            if ($this->hasPermission($permission)) {
                return $path;
            }
        }

        return '/dashboard';
    }

    /**
     * Retourne la liste de toutes les permissions avec leur valeur booléenne pour l'utilisateur
     */
    public function getPermissionsArray(): array
    {
        $perms = [
            'creer_membre', 'modifier_membre', 'supprimer_membre',
            'creer_cycle', 'demarrer_cycle', 'cloturer_cycle', 'cloturer_tour',
            'enregistrer_paiement', 'enregistrer_paiement_manuel', 'corriger_paiement', 'annuler_paiement',
            'payer_penalite', 'annuler_penalite',
            'utiliser_caution',
            'consulter_moyens_paiement', 'creer_moyen_paiement', 'modifier_moyen_paiement',
            'activer_moyen_paiement', 'desactiver_moyen_paiement',
            'creer_utilisateur', 'changer_beneficiaire',
            'penalite.consulter', 'penalite.appliquer', 'penalite.annuler',
            'parametre_penalite.gerer', 'regle_penalite.gerer',
            'voir_membres', 'voir_cycles', 'voir_parametres_cycle', 'voir_cotisations', 'voir_utilisateurs',
            'voir_roles', 'personnaliser_role', 'voir_statuts_membres', 'voir_statuts_utilisateurs',
            'voir_types_pieces', 'voir_periodicites', 'voir_devises', 'voir_charte',
            'voir_abonnement', 'renouveler_abonnement', 'voir_moyens_paiement', 'voir_parametres_penalites',
            'voir_regles_penalites',
            'consulter',
        ];

        // Charger aussi les permissions personnalisées définies dans la table permissions
        $dbPermsQuery = Permission::withoutGlobalScopes()
            ->where(function ($q) {
                $associationId = $this->effectiveAssociationId();
                $q->where('association_id', $associationId)
                    ->orWhereNull('association_id');
            });

        if (! $this->isSuperAdmin() && ! $this->isPlatformAdmin()) {
            $dbPermsQuery->where('nom', 'not like', '%_plateforme')
                ->where('nom', 'not like', 'plateforme.%');
        }

        $dbPerms = $dbPermsQuery->pluck('nom')->toArray();
        $allPerms = array_unique(array_merge($perms, $dbPerms));

        $result = [];
        foreach ($allPerms as $p) {
            $result[$p] = $this->hasPermission($p);
        }

        return $result;
    }
}
