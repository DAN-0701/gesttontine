<?php

namespace App\Models;

use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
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

    protected $table = 'users';

    public $timestamps = true;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'association_id',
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
        return $this->association_id === null;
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
            return (int) $this->association_id;
        }

        if (! $this->isSuperAdmin()) {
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
     * Indique si le Super Administrateur administre actuellement une association active.
     */
    public function isAdministeringAssociation(): bool
    {
        return $this->isSuperAdmin() && $this->effectiveAssociationId() !== null;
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
        if (! $this->role_id) {
            return null;
        }

        $assigned = Role::withoutGlobalScopes()
            ->where('id', $this->role_id)
            ->whereNull('deleted_at')
            ->first();

        if (! $assigned) {
            return null;
        }

        // Un rôle de l'association portant le même nom que le rôle assigné
        // (généralement global) est prioritaire au sein de cette association.
        if ($this->association_id !== null) {
            $override = Role::withoutGlobalScopes()
                ->where('association_id', $this->association_id)
                ->where('nom', $assigned->nom)
                ->whereNull('deleted_at')
                ->where('statut', true)
                ->first();

            if ($override) {
                return $override;
            }
        }

        if ($assigned->association_id === null && $this->association_id !== null) {
            $associationStatus = DB::table('association_role_settings')
                ->where('association_id', $this->association_id)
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

    public function isAssociationAdmin(): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($this->role_id) {
            $role = $this->effectiveRole();

            return $role !== null && strtolower($role->nom) === 'administrateur';
        }

        if ($this->role === 'administrateur') {
            return true;
        }

        $role = $this->effectiveRole();

        return $role !== null && strtolower($role->nom) === 'administrateur';
    }

    public function isMfaMandatory(): bool
    {
        return $this->isSuperAdmin() || $this->isAssociationAdmin();
    }

    public function requiresMfa(): bool
    {
        return $this->isMfaMandatory() || (bool) $this->mfa_enabled;
    }

    /**
     * Vérifier si l'utilisateur possède une permission
     *
     * Règle de priorité :
     * 1. Super Admin de la plateforme => toujours true
     * 2. Droit verrouillé par le superadministrateur => sa valeur l'emporte toujours
     * 3. Admin de l'association => true, sauf droit verrouillé
     * 4. Si une entrée existe dans 'user_permissions' => la valeur 'autorise' l'emporte
     * 5. Si le rôle possède la permission via 'roles_permissions' => true
     * 6. Droits par défaut basés sur l'ancien string 'role' pour rétrocompatibilité
     */
    public function hasPermission(string $permissionNom): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        // On utilise withoutGlobalScopes() pour éviter l'interférence du scope
        // BelongsToAssociation qui peut empêcher de trouver les enregistrements.
        // On récupère TOUS les IDs de permission correspondant au nom (global + association)
        $permissionIds = Permission::withoutGlobalScopes()
            ->where('nom', $permissionNom)
            ->where(function ($q) {
                $q->where('association_id', $this->association_id)
                    ->orWhereNull('association_id');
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
                ->first();

            if ($lockedOverride !== null) {
                return (bool) $lockedOverride->autorise;
            }
        }

        // 3. Admin de l'association
        if ($this->isAssociationAdmin()) {
            return true;
        }

        // 4. Recherche d'une permission personnalisée explicite (table user_permissions)
        if (! empty($permissionIds)) {
            $customPermission = UserPermission::withoutGlobalScopes()
                ->where('user_id', $this->id)
                ->whereIn('permission_id', $permissionIds)
                ->first();

            if ($customPermission !== null) {
                return (bool) $customPermission->autorise;
            }
        }

        // 5. Vérification via le rôle dynamique (table roles_permissions)
        $effectiveRole = $this->effectiveRole();
        if ($effectiveRole) {
            if ($effectiveRole->association_id === null && $this->association_id !== null) {
                $roleSettings = DB::table('association_role_settings')
                    ->where('association_id', $this->association_id)
                    ->where('role_id', $effectiveRole->id)
                    ->first();

                if ($roleSettings && $roleSettings->permissions_customized) {
                    return ! empty($permissionIds) && DB::table('association_role_permissions')
                        ->where('association_id', $this->association_id)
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

        // 6. Rétro-compatibilité avec les rôles codés en dur
        return match ($this->role) {
            'gestionnaire' => match ($permissionNom) {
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
        $dbPerms = Permission::withoutGlobalScopes()
            ->where(function ($q) {
                $q->where('association_id', $this->association_id)
                    ->orWhereNull('association_id');
            })
            ->pluck('nom')->toArray();
        $allPerms = array_unique(array_merge($perms, $dbPerms));

        $result = [];
        foreach ($allPerms as $p) {
            $result[$p] = $this->hasPermission($p);
        }

        return $result;
    }
}
