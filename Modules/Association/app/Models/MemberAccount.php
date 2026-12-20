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
        'temporary_password_expires_at',
        'mfa_enabled',
        'mfa_code_hash',
        'mfa_expires_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'mfa_code_hash',
    ];

    protected $casts = [
        'password' => 'hashed',
        'actif' => 'boolean',
        'force_password_change' => 'boolean',
        'temporary_password_expires_at' => 'datetime',
        'mfa_enabled' => 'boolean',
        'mfa_expires_at' => 'datetime',
    ];

    public function member()
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    public function requiresMfa(): bool
    {
        return (bool) $this->mfa_enabled;
    }
}
