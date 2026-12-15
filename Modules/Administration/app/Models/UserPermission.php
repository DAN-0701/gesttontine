<?php

namespace Modules\Administration\Models;

use App\Models\Users;
use Illuminate\Database\Eloquent\Model;

class UserPermission extends Model
{
    protected $table = 'user_permissions';

    protected $fillable = [
        'user_id',
        'permission_id',
        'association_id',
        'autorise',
        'locked_by_superadmin',
    ];

    protected $casts = [
        'autorise' => 'boolean',
        'locked_by_superadmin' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(Users::class, 'user_id');
    }

    public function permission()
    {
        return $this->belongsTo(Permission::class, 'permission_id');
    }
}
