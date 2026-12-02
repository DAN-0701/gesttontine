<?php

namespace Modules\Association\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Modules\Members\Models\members as Member;

class MemberAccount extends Authenticatable
{
    use Notifiable;

    protected $table = 'member_accounts';

    protected $fillable = [
        'member_id',
        'login',
        'password',
        'actif',
        'force_password_change',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'password' => 'hashed',
        'actif' => 'boolean',
        'force_password_change' => 'boolean',
    ];

    public function member()
    {
        return $this->belongsTo(Member::class, 'member_id');
    }
}
