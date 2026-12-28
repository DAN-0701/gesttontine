<?php

namespace Modules\SuperAdmin\Http\Controllers;

use App\Models\Users;
use Inertia\Inertia;
use Modules\Association\Models\Association;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\Role;
use Modules\Gestionnaire\Http\Controllers\PlatformAdminController;
use Modules\Gestionnaire\Models\Notification;
use Symfony\Component\HttpFoundation\Response;

/**
 * Façade du module SuperAdmin : réutilise les contrôleurs, permissions,
 * notifications et journal d'audit existants de Modules\Administration sans
 * dupliquer la logique métier ni déplacer les migrations déjà exécutées.
 */
class SuperAdminModuleController extends PlatformAdminController
{
    public function index(): Response
    {
        $user = auth('web')->user();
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
            'user_id' => $user->id,
            'action' => 'module.superadmin.consultation',
            'model_type' => 'module',
            'model_id' => null,
            'nouvelles_valeurs' => ['module' => 'SuperAdmin'],
            'ip_address' => request()->ip(),
        ]);

        // Sonde de module JSON : une visite Inertia doit etre redirigee vers
        // l'espace fonctionnel /super-admin/* sans jamais recevoir de JSON brut.
        if (request()->header('X-Inertia')) {
            return Inertia::location($user->homePath());
        }

        return response()->json([
            'module' => 'SuperAdmin',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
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
