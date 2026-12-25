<?php

namespace Modules\Gestionnaire\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Gestionnaire\Http\Controllers\AssociationAdminController;
use Modules\Association\Models\Association;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\Permission;

/**
 * Façade du module Gestionnaire : délègue les opérations associatives aux
 * contrôleurs existants et applique les mêmes permissions et journal d'audit.
 */
class GestionnaireModuleController extends AssociationAdminController
{
    public function index(): JsonResponse
    {
        $user = auth('web')->user();
        $associationId = $user->effectiveAssociationId();

        AuditLog::create([
            'association_id' => $associationId,
            'user_id' => $user->id,
            'action' => 'module.gestionnaire.consultation',
            'model_type' => 'module',
            'model_id' => null,
            'nouvelles_valeurs' => ['module' => 'Gestionnaire'],
            'ip_address' => request()->ip(),
        ]);

        $permissions = Permission::withoutGlobalScopes()
            ->whereNull('association_id')
            ->orderBy('nom')
            ->get(['nom'])
            ->pluck('nom')
            ->filter(fn (string $nom) => $user->hasPermission($nom))
            ->values()
            ->all();

        return response()->json([
            'module' => 'Gestionnaire',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'association_id' => $associationId,
                'is_super_admin' => false,
                'is_platform_admin' => false,
                'is_gestionnaire' => true,
            ],
            'association' => $associationId ? Association::withoutGlobalScopes()->find($associationId)?->only(['id', 'nom', 'statut']) : null,
            'permissions_effectives' => $permissions,
        ]);
    }
}
