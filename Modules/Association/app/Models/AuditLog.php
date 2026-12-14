<?php

namespace Modules\Association\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLog extends Model
{
    protected $table = 'audit_logs';

    /**
     * En mode Administration Association, toute action est attribuée au Super
     * Administrateur qui l'a effectivement réalisée, jamais à un admin local.
     */
    protected static function booted(): void
    {
        static::creating(function (AuditLog $log) {
            $user = Auth::user();

            if ($user && method_exists($user, 'isAdministeringAssociation') && $user->isAdministeringAssociation()) {
                $log->user_id = $user->id;
            }
        });
    }

    protected $fillable = [
        'association_id',
        'user_id',
        'action',
        'model_type',
        'model_id',
        'anciennes_valeurs',
        'nouvelles_valeurs',
        'ip_address',
    ];

    protected $casts = [
        'anciennes_valeurs' => 'array',
        'nouvelles_valeurs' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id')->withoutGlobalScopes();
    }

    public function association()
    {
        return $this->belongsTo(Association::class, 'association_id');
    }
}
