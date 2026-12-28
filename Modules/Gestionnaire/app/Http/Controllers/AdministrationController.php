<?php

namespace Modules\Gestionnaire\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Modules\Gestionnaire\Models\Permission;
use Modules\Gestionnaire\Models\UserPermission;

class AdministrationController extends Controller
{
    /**
     * Vérifier que l'utilisateur connecté est un super admin
     */
    private function checkAdmin()
    {
        $user = Auth::user();
        if (! $user || ! method_exists($user, 'isGestionnaire') || ! $user->isGestionnaire()) {
            abort(403, 'Accès réservé au gestionnaire de l’association.');
        }
    }

    /**
     * Affichage de la matrice de gestion des permissions
     */
    public function index()
    {
        $this->checkAdmin();

        $users = Users::whereIn('role', ['gestionnaire', 'responsable_operations', 'administrateur', 'tresorier'])
            ->with(['userPermissions.permission'])
            ->get()
            ->map(function ($u) {
                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $u->role,
                    'permissions' => $u->userPermissions->map(fn ($up) => [
                        'permission_id' => $up->permission_id,
                        'permission_nom' => $up->permission ? $up->permission->nom : null,
                        'autorise' => (bool) $up->autorise,
                        'locked_by_superadmin' => (bool) $up->locked_by_superadmin,
                    ]),
                ];
            });

        $permissions = Permission::where('nom', 'not like', '%_plateforme')->get();

        return Inertia::render('Administration/Index', [
            'users' => $users,
            'permissions' => $permissions,
        ]);
    }

    /**
     * Attribuer ou mettre à jour une permission personnalisée pour un utilisateur
     * autorise = true : accorde explicitement
     * autorise = false : retire explicitement
     */
    public function setPermission(Request $request)
    {
        $this->checkAdmin();

        $data = $request->validate([
            'user_id' => 'required|exists:users,id',
            'permission_id' => 'required|exists:permissions,id',
            'autorise' => 'required|boolean',
        ]);

        $permission = Permission::withoutGlobalScopes()->find($data['permission_id']);
        if ($permission && str_ends_with((string) $permission->nom, '_plateforme')) {
            abort(403, 'Les permissions plateforme sont réservées au Super Administrateur.');
        }

        if ($this->isLockedOverride($data['user_id'], $data['permission_id'])) {
            abort(403, 'Ce droit est verrouillé ; seule sa restitution par le superadministrateur est autorisée.');
        }

        UserPermission::updateOrCreate(
            [
                'user_id' => $data['user_id'],
                'permission_id' => $data['permission_id'],
            ],
            [
                'autorise' => $data['autorise'],
            ]
        );

        return redirect()->back()->with('success', 'Permission mise à jour avec succès.');
    }

    /**
     * Réinitialiser une permission pour qu'elle reprenne le comportement par défaut du rôle
     */
    public function resetPermission(Request $request)
    {
        $this->checkAdmin();

        $data = $request->validate([
            'user_id' => 'required|exists:users,id',
            'permission_id' => 'required|exists:permissions,id',
        ]);

        $permission = Permission::withoutGlobalScopes()->find($data['permission_id']);
        if ($permission && str_ends_with((string) $permission->nom, '_plateforme')) {
            abort(403, 'Les permissions plateforme sont réservées au Super Administrateur.');
        }

        if ($this->isLockedOverride($data['user_id'], $data['permission_id'])) {
            abort(403, 'Ce droit est verrouillé ; seule sa restitution par le superadministrateur est autorisée.');
        }

        UserPermission::where('user_id', $data['user_id'])
            ->where('permission_id', $data['permission_id'])
            ->delete();

        return redirect()->back()->with('success', 'Permission réinitialisée aux droits du rôle.');
    }

    private function isLockedOverride(int $userId, int $permissionId): bool
    {
        return UserPermission::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->where('permission_id', $permissionId)
            ->where('locked_by_superadmin', true)
            ->exists();
    }
}
