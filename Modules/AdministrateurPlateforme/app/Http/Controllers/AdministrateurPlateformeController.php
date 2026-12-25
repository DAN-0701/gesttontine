<?php

namespace Modules\AdministrateurPlateforme\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Gestionnaire\Http\Controllers\PlatformAdminController;
use Modules\Association\Models\Association;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\Permission;

/**
 * Espace de l'Administrateur plateforme : compte entreprise identifié par le
 * rôle global platform_admin, dont les permissions sont définies par le
 * Super Admin. Aucun accès implicite aux associations ni aux fonctions
 * réservées au Super Admin.
 */
class AdministrateurPlateformeController extends PlatformAdminController
{
    public function index(Request $request): JsonResponse|RedirectResponse
    {
        $user = auth('web')->user();

        if ($request->header('X-Inertia')) {
            return redirect($user->homePath());
        }

        AuditLog::create([
            'association_id' => null,
            'user_id' => $user->id,
            'action' => 'module.administrateur_plateforme.consultation',
            'model_type' => 'module',
            'model_id' => null,
            'nouvelles_valeurs' => ['module' => 'AdministrateurPlateforme'],
            'ip_address' => $request->ip(),
        ]);

        return response()->json([
            'module' => 'AdministrateurPlateforme',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'association_id' => null,
                'is_super_admin' => false,
                'is_platform_admin' => true,
                'is_company_account' => true,
            ],
            'permissions_plateforme' => $this->platformPermissions($user->id),
        ]);
    }

    public function listeAssociations(): JsonResponse
    {
        $user = auth('web')->user();
        abort_unless($user->hasPermission('gerer_associations_plateforme'), 403,
            'La permission gerer_associations_plateforme est requise.');

        return response()->json([
            'associations' => Association::withoutGlobalScopes()
                ->orderBy('nom')
                ->get(['id', 'nom', 'statut']),
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function platformPermissions(int $userId): array
    {
        $roleId = \Modules\Association\Models\Role::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('nom', 'platform_admin')
            ->value('id');

        $query = Permission::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where(function ($q) use ($userId, $roleId) {
                $q->whereIn('id', function ($sub) use ($userId) {
                    $sub->select('permission_id')
                        ->from('user_permissions')
                        ->where('user_id', $userId)
                        ->where('autorise', true);
                });
                if ($roleId) {
                    $q->orWhereIn('id', function ($sub) use ($roleId) {
                        $sub->select('permission_id')
                            ->from('roles_permissions')
                            ->where('role_id', $roleId);
                    });
                }
            })
            ->where('nom', 'like', '%_plateforme');

        return $query->orderBy('nom')->pluck('nom')->all();
    }
}
