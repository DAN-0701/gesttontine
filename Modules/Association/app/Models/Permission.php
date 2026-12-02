<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\BelongsToAssociation;

class Permission extends Model
{
    use HasFactory, BelongsToAssociation;

    protected $table = 'permissions';

    protected $fillable = [
        'association_id',
        'nom',
        'description',
        'groupe',
        'est_defaut',
    ];

    protected $casts = [
        'est_defaut' => 'boolean',
    ];

    public function roles()
    {
        return $this->belongsToMany(Role::class, 'roles_permissions', 'permission_id', 'role_id');
    }
}
