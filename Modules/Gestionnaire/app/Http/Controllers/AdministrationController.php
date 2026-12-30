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
    private function checkAdmin(): Users
    {
        $user = Auth::user();
        if (! $user instanceof Users) {
            abort(403, 'Accès réservé au gestionnaire de l’association.');
        }

        if (! $user->isGestionnaire()) {
            abort(403, 'Accès réservé au gestionnaire de l’association.');
        }

        if ($user->effectiveAssociationId() === null) {
            abort(403, "Aucune association active sélectionnée.");
        }

        return $user;
    }

    /**
     * Affichage de la matrice de gestion des permissions
     */
    public function index()
    {
        $actor = $this->checkAdmin();
        $assocId = (int) $actor->effectiveAssociationId();

        $users = Users::withoutGlobalScopes()
            ->where('association_id', $assocId)
            ->whereIn('role', ['gestionnaire', 'responsable_operations', 'administrateur', 'tresorier'])
            ->with(['userPermissions' => fn ($q) => $q->withoutGlobalScopes()->where(function ($sub) use ($assocId) {
                $sub->where('association_id', $assocId)->orWhereNull('association_id');
            }), 'userPermissions.permission'])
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

        $permissions = Permission::withoutGlobalScopes()
            ->where(function ($q) use ($assocId) {
                $q->whereNull('association_id')->orWhere('association_id', $assocId);
            })
            ->where('nom', 'not like', '%_plateforme')
            ->where('nom', 'not like', 'plateforme.%')
            ->get();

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
        $actor = $this->checkAdmin();
        $assocId = (int) $actor->effectiveAssociationId();

        $data = $request->validate([
            'user_id' => 'required|exists:users,id',
            'permission_id' => 'required|exists:permissions,id',
            'autorise' => 'required|boolean',
        ]);

        $targetUser = $this->resolveAuthorizedTargetUser($actor, (int) $data['user_id'], $assocId);
        $permission = $this->resolveAuthorizedPermission((int) $data['permission_id'], $assocId);

        if ($this->isLockedOverride($targetUser->id, $permission)) {
            abort(403, 'Ce droit est verrouillé ; seule sa restitution par le superadministrateur est autorisée.');
        }

        UserPermission::updateOrCreate(
            [
                'user_id' => $targetUser->id,
                'permission_id' => $permission->id,
                'association_id' => $assocId,
            ],
            [
                'association_id' => $assocId,
                'autorise' => (bool) $data['autorise'],
                'locked_by_superadmin' => ! (bool) $data['autorise'],
            ]
        );

        return redirect()->back()->with('success', 'Permission mise à jour avec succès.');
    }

    /**
     * Réinitialiser une permission pour qu'elle reprenne le comportement par défaut du rôle
     */
    public function resetPermission(Request $request)
    {
        $actor = $this->checkAdmin();
        $assocId = (int) $actor->effectiveAssociationId();

        $data = $request->validate([
            'user_id' => 'required|exists:users,id',
            'permission_id' => 'required|exists:permissions,id',
        ]);

        $targetUser = $this->resolveAuthorizedTargetUser($actor, (int) $data['user_id'], $assocId);
        $permission = $this->resolveAuthorizedPermission((int) $data['permission_id'], $assocId);

        if ($this->isLockedOverride($targetUser->id, $permission)) {
            abort(403, 'Ce droit est verrouillé ; seule sa restitution par le superadministrateur est autorisée.');
        }

        UserPermission::withoutGlobalScopes()
            ->where('user_id', $targetUser->id)
            ->where('permission_id', $permission->id)
            ->where('association_id', $assocId)
            ->where('locked_by_superadmin', false)
            ->delete();

        return redirect()->back()->with('success', 'Permission réinitialisée aux droits du rôle.');
    }

    private function resolveAuthorizedTargetUser(Users $actor, int $targetUserId, int $assocId): Users
    {
        $target = Users::withoutGlobalScopes()->findOrFail($targetUserId);

        if ($target->isSuperAdmin() || $target->isPlatformAdmin() || $target->association_id === null) {
            abort(403, 'Action non autorisée sur ce compte.');
        }

        if ((int) $target->association_id !== $assocId) {
            abort(403, 'Cet utilisateur appartient à une autre association.');
        }

        if ((int) $target->id === (int) $actor->id) {
            abort(403, 'Vous ne pouvez pas modifier vos propres permissions.');
        }

        return $target;
    }

    private function resolveAuthorizedPermission(int $permissionId, int $assocId): Permission
    {
        $permission = Permission::withoutGlobalScopes()->findOrFail($permissionId);

        if (Users::isPlatformPermissionName((string) $permission->nom)) {
            abort(403, 'Les permissions plateforme sont réservées au Super Administrateur.');
        }

        if ($permission->association_id !== null && (int) $permission->association_id !== $assocId) {
            abort(403, 'Cette permission appartient à une autre association.');
        }

        return $permission;
    }

    private function isLockedOverride(int $userId, Permission $permission): bool
    {
        $sameNameIds = Permission::withoutGlobalScopes()
            ->where('nom', $permission->nom)
            ->pluck('id')
            ->all();

        return UserPermission::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->whereIn('permission_id', $sameNameIds)
            ->where('locked_by_superadmin', true)
            ->exists();
    }
}
