<?php

namespace Modules\Association\Models;

use App\Models\User;
use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Role extends Model
{
    use BelongsToAssociation, HasFactory, SoftDeletes;

    protected $table = 'roles';

    protected $fillable = [
        'association_id',
        'nom',
        'description',
        'statut',
        'est_defaut',
    ];

    protected $casts = [
        'statut' => 'boolean',
        'est_defaut' => 'boolean',
    ];

    public function permissions()
    {
        return $this->belongsToMany(Permission::class, 'roles_permissions', 'role_id', 'permission_id');
    }

    public function users()
    {
        return $this->hasMany(User::class, 'role_id');
    }

    /**
     * Premier rôle attribué lors de la création d'une association : le
     * gestionnaire (successeur de l'ancien administrateur d'association).
     * L'ancien nom reste accepté en repli pour les bases non migrées.
     */
    public static function premierRoleAssociation(): ?self
    {
        return self::ordonnerParPrioriteAssociation()
            ->whereNull('association_id')
            ->whereIn('nom', ['gestionnaire', 'administrateur'])
            ->whereNull('deleted_at')
            ->first();
    }

    /**
     * Place le gestionnaire en tête de liste, puis les rôles associatifs
     * courants, avant le tri alphabétique des autres rôles.
     */
    public static function ordonnerParPrioriteAssociation(?Builder $query = null): Builder
    {
        return ($query ?? self::withoutGlobalScopes())->orderByRaw(
            "CASE LOWER(nom) WHEN 'gestionnaire' THEN 0 WHEN 'administrateur' THEN 1 "
            ."WHEN 'responsable_operations' THEN 2 WHEN 'tresorier' THEN 3 ELSE 4 END"
        )->orderBy('nom');
    }
}
