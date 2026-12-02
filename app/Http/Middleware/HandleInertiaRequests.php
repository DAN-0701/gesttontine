<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use Illuminate\Support\Facades\Auth;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();
        $memberAccount = Auth::guard('member')->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id'                   => $user->id,
                    'name'                 => $user->name,
                    'email'                => $user->email,
                    'role'                 => $user->roleModel ? $user->roleModel->nom : $user->role,
                    'association_id'       => $user->association_id,
                    'association_nom'      => $user->association ? $user->association->nom : null,
                    'is_super_admin'       => method_exists($user, 'isSuperAdmin') ? $user->isSuperAdmin() : ($user->association_id === null),
                    'is_association_admin' => method_exists($user, 'isAssociationAdmin') ? $user->isAssociationAdmin() : ($user->role === 'administrateur'),
                    'permissions'          => method_exists($user, 'getPermissionsArray')
                        ? $user->getPermissionsArray()
                        : [],
                ] : null,
                'member' => $memberAccount ? [
                    'id'       => $memberAccount->id,
                    'login'    => $memberAccount->login,
                    'name'     => $memberAccount->member ? "{$memberAccount->member->prenom} {$memberAccount->member->nom}" : $memberAccount->login,
                    'email'    => $memberAccount->member ? $memberAccount->member->email : $memberAccount->login,
                    'role'     => 'membre',
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error'   => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
