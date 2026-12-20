<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MfaLoginChallenge extends Model
{
    protected $fillable = [
        'account_type',
        'account_id',
        'guard',
        'token_hash',
        'ip_address',
        'user_agent',
        'expires_at',
        'decision',
        'decided_at',
        'consumed_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'decided_at' => 'datetime',
        'consumed_at' => 'datetime',
    ];
}
