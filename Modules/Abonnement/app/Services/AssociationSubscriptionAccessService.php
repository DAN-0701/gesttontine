<?php

namespace Modules\Abonnement\Services;

use App\Models\Users;
use Carbon\Carbon;
use Modules\Abonnement\Models\AssociationAbonnement;
use Modules\Association\Models\Association;
use Modules\Association\Models\AuditLog;

class AssociationSubscriptionAccessService
{
    public function isExpired(?Association $association): bool
    {
        if (! $association) {
            return false;
        }

        $today = Carbon::today()->toDateString();
        $hasValidSubscription = AssociationAbonnement::query()
            ->where('association_id', $association->id)
            ->where('statut', 'actif')
            ->whereDate('date_fin', '>=', $today)
            ->exists();

        if ($hasValidSubscription) {
            return false;
        }

        $hasExpiredSubscription = AssociationAbonnement::query()
            ->where('association_id', $association->id)
            ->whereIn('statut', ['actif', 'expire'])
            ->whereDate('date_fin', '<', $today)
            ->exists();

        if (! $hasExpiredSubscription) {
            return false;
        }

        if ($association->statut === 'en_activite') {
            return true;
        }

        return $this->isSuspendedForExpiredSubscription($association);
    }

    public function isSuspendedForExpiredSubscription(?Association $association): bool
    {
        if (! $association || $association->statut !== 'suspendue') {
            return false;
        }

        $lastStatusChange = AuditLog::query()
            ->where('association_id', $association->id)
            ->where('model_type', 'Association')
            ->where('model_id', $association->id)
            ->whereIn('action', [
                'suspension_abonnement',
                'changement_statut_association',
                'suspension_association_souscription',
                'reactivation_abonnement',
                'reactivation_association_souscription',
            ])
            ->latest('id')
            ->first();

        return $lastStatusChange?->action === 'suspension_abonnement'
            && data_get($lastStatusChange->nouvelles_valeurs, 'motif') === 'abonnement_expire';
    }

    public function canRecover(Users $user): bool
    {
        return $user->effectiveAssociationId() !== null
            && ($user->isAssociationAdmin() || $user->hasPermission('renouveler_abonnement'));
    }

    public function canView(Users $user): bool
    {
        return $user->effectiveAssociationId() !== null
            && ($user->isAssociationAdmin()
                || $user->hasPermission('voir_abonnement')
                || $this->canRecover($user));
    }

    public function canRenew(Users $user): bool
    {
        return $user->effectiveAssociationId() !== null
            && $user->hasPermission('renouveler_abonnement');
    }
}
