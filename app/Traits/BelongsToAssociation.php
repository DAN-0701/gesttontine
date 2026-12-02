<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

trait BelongsToAssociation
{
    protected static function bootBelongsToAssociation(): void
    {
        static::addGlobalScope('association_filter', function (Builder $builder) {
            static $resolving = false;
            if ($resolving || app()->runningInConsole()) {
                return;
            }

            $resolving = true;
            try {
                // Si utilisateur gestionnaire / admin connecté
                if (Auth::guard('web')->check()) {
                    $user = Auth::guard('web')->user();
                    if ($user && $user->association_id !== null) {
                        $builder->where($builder->getModel()->getTable() . '.association_id', $user->association_id);
                    }
                }
                // Si membre connecté
                elseif (Auth::guard('member')->check()) {
                    $memberAccount = Auth::guard('member')->user();
                    if ($memberAccount && $memberAccount->member && $memberAccount->member->association_id !== null) {
                        $builder->where($builder->getModel()->getTable() . '.association_id', $memberAccount->member->association_id);
                    }
                }
            } finally {
                $resolving = false;
            }
        });

        // Assigner automatiquement l'association_id lors de la création si non défini
        static::creating(function ($model) {
            static $assigning = false;
            if ($assigning) {
                return;
            }
            $assigning = true;
            try {
                if (empty($model->association_id) && Auth::guard('web')->check()) {
                    $user = Auth::guard('web')->user();
                    if ($user && $user->association_id !== null) {
                        $model->association_id = $user->association_id;
                    }
                }
            } finally {
                $assigning = false;
            }
        });
    }

    public function association()
    {
        return $this->belongsTo(\Modules\Association\Models\Association::class, 'association_id');
    }
}
