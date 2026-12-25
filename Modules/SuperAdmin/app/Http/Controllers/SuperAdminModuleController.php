<?php

namespace Modules\SuperAdmin\Http\Controllers;

use App\Models\Users;
use Illuminate\Http\JsonResponse;
use Modules\Gestionnaire\Http\Controllers\PlatformAdminController;
use Modules\Gestionnaire\Models\Notification;
use Modules\Association\Models\Association;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\Role;

/**
 * Façade du module SuperAdmin : réutilise les contrôleurs, permissions,
 * notifications et journal d'audit existants de Modules\Administration sans
 * dupliquer la logique métier ni déplacer les migrations déjà exécutées.
 */
class SuperAdminModuleController extends PlatformAdminController
{
    public function index(): JsonResponse
    {
        $superAdmins = Users::withoutGlobalScopes()->where('is_super_admin', true)->count();
        $platformRoleId = Role::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('nom', 'platform_admin')
            ->value('id');
        $platformAdmins = Users::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('is_super_admin', false)
            ->when($platformRoleId, fn ($query) => $query->where('role_id', $platformRoleId))
            ->count();

        AuditLog::create([
            'association_id' => null,
            'user_id' => auth('web')->id(),
            'action' => 'module.superadmin.consultation',
            'model_type' => 'module',
            'model_id' => null,
            'nouvelles_valeurs' => ['module' => 'SuperAdmin'],
            'ip_address' => request()->ip(),
        ]);

        return response()->json([
            'module' => 'SuperAdmin',
            'user' => [
                'id' => auth('web')->id(),
                'name' => auth('web')->user()->name,
                'email' => auth('web')->user()->email,
                'is_super_admin' => true,
                'is_platform_admin' => false,
                'is_company_account' => true,
            ],
            'gouvernance' => [
                'super_admins' => $superAdmins,
                'administrateurs_plateforme' => $platformAdmins,
                'associations' => Association::withoutGlobalScopes()->count(),
                'notifications_non_lues' => Notification::where('lue', false)->count(),
                'role_platform_admin_existe' => Role::withoutGlobalScopes()
                    ->whereNull('association_id')
                    ->where('nom', 'platform_admin')
                    ->exists(),
            ],
        ]);
    }
}
