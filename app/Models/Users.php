<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Modules\Cotisation\Models\Paiements;
use Modules\Cotisation\Models\Penalites;
use Modules\Cycle\Models\Cycle;
use Modules\Association\Models\Permission;
use Modules\Association\Models\UserPermission;
use Modules\Association\Models\Role;
use Modules\Association\Models\StatutUser;
use Modules\Association\Models\Association;
use App\Traits\BelongsToAssociation;

class Users extends Authenticatable
{
    use HasFactory, Notifiable, BelongsToAssociation;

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

    public function isAssociationAdmin(): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }
        if ($this->role === 'administrateur') {
            return true;
        }
        if ($this->roleModel && strtolower($this->roleModel->nom) === 'administrateur') {
            return true;
        }
        return false;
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

        if (!empty($permissionIds)) {
            $customPermission = UserPermission::withoutGlobalScopes()
                ->where('user_id', $this->id)
                ->whereIn('permission_id', $permissionIds)
                ->first();

            if ($customPermission !== null) {
                return (bool) $customPermission->autorise;
            }
        }

        // 3. Vérification via le rôle dynamique (table roles_permissions)
        if ($this->role_id) {
            $hasRolePerm = Role::withoutGlobalScopes()
                ->where('id', $this->role_id)
                ->whereHas('permissions', fn($q) => $q->withoutGlobalScopes()->where('nom', $permissionNom))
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
                'consulter' => true,
                default => false,
            },
            'tresorier' => match ($permissionNom) {
                'enregistrer_paiement', 'enregistrer_paiement_manuel', 'corriger_paiement',
                'payer_penalite', 'utiliser_caution',
                'penalite.consulter', 'penalite.appliquer', 'penalite.annuler',
                'consulter_moyens_paiement',
                'consulter' => true,
                default => false,
            },
            default => false,
        };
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
