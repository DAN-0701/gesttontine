<?php

namespace App\Models;

use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Modules\Association\Models\Association;
use Modules\Association\Models\AutorisationAssistance;
use Modules\Association\Models\DemandeAssistance;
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
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'force_password_change' => 'boolean',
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
     * Lot 3 : un Super Administrateur (association_id = null) peut activer un
     * mode assistance. L'association assistée est alors stockée en session et
     * sert de contexte à toutes les requêtes (scopes, créations, contrôleurs)
     * sans jamais modifier son association_id d'origine.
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

        $assocId = $request->session()->get('assistance_association_id');

        return $assocId ? (int) $assocId : null;
    }

    /**
     * Indique si un Super Administrateur agit en mode assistance.
     */
    public function isInAssistanceMode(): bool
    {
        return $this->isSuperAdmin() && $this->effectiveAssociationId() !== null;
    }

    /**
     * Identifiant de l'autorisation d'assistance liée à la session courante.
     */
    public function assistanceAuthorizationId(): ?int
    {
        if (! $this->isSuperAdmin() || ! app()->bound('session')) {
            return null;
        }

        $request = request();

        if (! $request || ! $request->hasSession()) {
            return null;
        }

        $id = $request->session()->get('assistance_autorisation_id');

        return $id ? (int) $id : null;
    }

    /**
     * Type d'assistance actif dans la session (lecture_seule / complete).
     */
    public function assistanceType(): ?string
    {
        if (! $this->isSuperAdmin() || ! app()->bound('session')) {
            return null;
        }

        $request = request();

        if (! $request || ! $request->hasSession()) {
            return null;
        }

        return $request->session()->get('assistance_type');
    }

    /**
     * Indique si l'assistance courante est en lecture seule.
     */
    public function isAssistanceReadOnly(): bool
    {
        return $this->isInAssistanceMode()
            && $this->assistanceType() === DemandeAssistance::TYPE_LECTURE_SEULE;
    }

    /**
     * Autorisation d'assistance active liée à la session (ou null).
     */
    public function assistanceAuthorization(): ?AutorisationAssistance
    {
        $id = $this->assistanceAuthorizationId();

        return $id
            ? AutorisationAssistance::withoutGlobalScopes()->find($id)
            : null;
    }

    /**
     * Association actuellement assistée (ou null hors assistance).
     */
    public function assistanceAssociation(): ?Association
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
        if ($this->role === 'administrateur') {
            return true;
        }

        $role = $this->effectiveRole();

        return $role !== null && strtolower($role->nom) === 'administrateur';
    }

    /**
     * Vérifier si l'utilisateur possède une permission
     *
     * Règle de priorité :
     * 1. Super Admin ou Admin de l'association => toujours true
     * 2. Si une entrée existe dans 'user_permissions' => la valeur 'autorise' l'emporte
     * 3. Si le rôle possède la permission via 'roles_permissions' => true
     * 4. Droits par défaut basés sur l'ancien string 'role' pour rétrocompatibilité
     */
    public function hasPermission(string $permissionNom): bool
    {
        // 1. Super Admin ou Admin de l'association
        if ($this->isSuperAdmin() || $this->isAssociationAdmin()) {
            return true;
        }

        // 2. Recherche d'une permission personnalisée explicite (table user_permissions)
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

        if (! empty($permissionIds)) {
            $customPermission = UserPermission::withoutGlobalScopes()
                ->where('user_id', $this->id)
                ->whereIn('permission_id', $permissionIds)
                ->first();

            if ($customPermission !== null) {
                return (bool) $customPermission->autorise;
            }
        }

        // 3. Vérification via le rôle dynamique (table roles_permissions)
        $effectiveRole = $this->effectiveRole();
        if ($effectiveRole) {
            $hasRolePerm = Role::withoutGlobalScopes()
                ->where('id', $effectiveRole->id)
                ->whereHas('permissions', fn ($q) => $q->withoutGlobalScopes()->where('nom', $permissionNom))
                ->exists();
            if ($hasRolePerm) {
                return true;
            }
        }

        // 4. Rétro-compatibilité avec les rôles codés en dur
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

        $candidates = [
            'voir_cycles' => '/dashboard',
            'voir_membres' => '/membres',
            'voir_cotisations' => '/cotisations',
            'penalite.consulter' => '/penalites',
            'voir_utilisateurs' => '/utilisateurs',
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
            'voir_membres', 'voir_cycles', 'voir_cotisations', 'voir_utilisateurs',
            'voir_roles', 'voir_statuts_membres', 'voir_statuts_utilisateurs',
            'voir_types_pieces', 'voir_periodicites', 'voir_devises', 'voir_charte',
            'voir_abonnement', 'voir_moyens_paiement', 'voir_parametres_penalites',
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
