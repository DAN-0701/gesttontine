<?php

namespace Modules\Association\Models;

use App\Models\User;
use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Model;

class UserPermission extends Model
{
    use BelongsToAssociation;

    protected $table = 'user_permissions';

    protected $fillable = [
        'association_id',
        'user_id',
        'permission_id',
        'autorise',
        'locked_by_superadmin',
    ];

    protected $casts = [
        'autorise' => 'boolean',
        'locked_by_superadmin' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function permission()
    {
        return $this->belongsTo(Permission::class, 'permission_id');
    }
}
