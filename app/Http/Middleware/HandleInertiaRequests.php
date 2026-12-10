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
                    'home_path'            => method_exists($user, 'homePath') ? $user->homePath() : '/dashboard',
                    'permissions'          => method_exists($user, 'getPermissionsArray')
                        ? $user->getPermissionsArray()
                        : [],
                ] : null,
                'member' => $memberAccount ? [
                    'id'              => $memberAccount->id,
                    'member_id'       => $memberAccount->member_id,
                    'login'           => $memberAccount->login,
                    'name'            => $memberAccount->member ? "{$memberAccount->member->prenom} {$memberAccount->member->nom}" : $memberAccount->login,
                    'nom'             => $memberAccount->member ? $memberAccount->member->nom : '',
                    'prenom'          => $memberAccount->member ? $memberAccount->member->prenom : '',
                    'email'           => $memberAccount->member ? $memberAccount->member->email : $memberAccount->login,
                    'telephone'       => $memberAccount->member ? $memberAccount->member->telephone : '',
                    'adresse'         => $memberAccount->member ? $memberAccount->member->adresse : '',
                    'association_nom' => $memberAccount->member && $memberAccount->member->association ? $memberAccount->member->association->nom : null,
                    'role'            => 'membre',
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error'   => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
