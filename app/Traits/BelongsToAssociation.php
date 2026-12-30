<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Association\Models\Association;

trait BelongsToAssociation
{
    private static function resolveMemberAssociationId($memberAccount): ?int
    {
        if (! $memberAccount) {
            return null;
        }

        // Utilise en priorité le résolveur centralisé multi-associations
        // (table member_account_members + association active en session).
        $resolved = app(\App\Services\ActiveMemberResolver::class)->resolve(
            \App\Support\LoginIdentity::fromMemberAccount($memberAccount)
        );

        return $resolved && $resolved->association_id !== null
            ? (int) $resolved->association_id
            : null;
    }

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
                    $assocId = $user && method_exists($user, 'effectiveAssociationId')
                        ? $user->effectiveAssociationId()
                        : ($user?->association_id);

                    if ($assocId !== null) {
                        $builder->where($builder->getModel()->getTable().'.association_id', $assocId);
                    }
                }
                // Si membre connecté
                elseif (Auth::guard('member')->check()) {
                    $memberAccount = Auth::guard('member')->user();
                    $assocId = self::resolveMemberAssociationId($memberAccount);
                    if ($assocId !== null) {
                        $builder->where($builder->getModel()->getTable().'.association_id', $assocId);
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
                if (empty($model->association_id)) {
                    if (Auth::guard('web')->check()) {
                        $user = Auth::guard('web')->user();
                        $assocId = $user && method_exists($user, 'effectiveAssociationId')
                            ? $user->effectiveAssociationId()
                            : ($user?->association_id);

                        if ($assocId !== null) {
                            $model->association_id = $assocId;
                        }
                    } elseif (Auth::guard('member')->check()) {
                        $memberAccount = Auth::guard('member')->user();
                        $assocId = self::resolveMemberAssociationId($memberAccount);
                        if ($assocId !== null) {
                            $model->association_id = $assocId;
                        }
                    }
                }
            } finally {
                $assigning = false;
            }
        });
    }

    public function association()
    {
        return $this->belongsTo(Association::class, 'association_id');
    }
}
