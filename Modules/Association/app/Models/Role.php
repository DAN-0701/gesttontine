<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\BelongsToAssociation;

class Role extends Model
{
    use HasFactory, SoftDeletes, BelongsToAssociation;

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
        return $this->hasMany(\App\Models\User::class, 'role_id');
    }
}
