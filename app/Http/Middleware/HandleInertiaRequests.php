<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Middleware;
use Modules\Association\Models\Association;
use Modules\Association\Models\ParametrePlateforme;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        // Toujours lire le guard « web » explicitement : sur les routes membres,
        // le middleware `auth:member` fait de « member » le guard par défaut de
        // la requête. `$request->user()` renverrait alors le compte membre,
        // exposé à tort comme utilisateur de la plateforme.
        $user = Auth::guard('web')->user();
        $memberAccount = Auth::guard('member')->user();

        // Contexte « Administration Association » du Super Administrateur.
        $isSuperAdmin = $user && method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin();
        $activeAssociationId = $isSuperAdmin
            ? $request->session()->get('active_association_id')
            : null;
        $activeAssociation = $activeAssociationId
            ? Association::find((int) $activeAssociationId)
            : null;
        $adminAssociationActif = $activeAssociation !== null;
        $superAdminAssociations = $isSuperAdmin
            ? Association::query()->orderBy('nom')->get(['id', 'nom', 'statut'])
            : collect();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->roleModel ? $user->roleModel->nom : $user->role,
                    'association_id' => $user->association_id,
                    'effective_association_id' => method_exists($user, 'effectiveAssociationId')
                        ? $user->effectiveAssociationId()
                        : $user->association_id,
                    'association_nom' => $user->association ? $user->association->nom : $activeAssociation?->nom,
                    'is_super_admin' => $isSuperAdmin,
                    'is_administering_association' => $adminAssociationActif,
                    'is_association_admin' => method_exists($user, 'isAssociationAdmin') ? $user->isAssociationAdmin() : ($user->role === 'administrateur'),
                    'home_path' => method_exists($user, 'homePath') ? $user->homePath() : '/dashboard',
                    'permissions' => method_exists($user, 'getPermissionsArray')
                        ? $user->getPermissionsArray()
                        : [],
                ] : null,
                'member' => $memberAccount ? [
                    'id' => $memberAccount->id,
                    'member_id' => $memberAccount->member_id,
                    'login' => $memberAccount->login,
                    'name' => $memberAccount->member ? "{$memberAccount->member->prenom} {$memberAccount->member->nom}" : $memberAccount->login,
                    'nom' => $memberAccount->member ? $memberAccount->member->nom : '',
                    'prenom' => $memberAccount->member ? $memberAccount->member->prenom : '',
                    'email' => $memberAccount->member ? $memberAccount->member->email : $memberAccount->login,
                    'telephone' => $memberAccount->member ? $memberAccount->member->telephone : '',
                    'adresse' => $memberAccount->member ? $memberAccount->member->adresse : '',
                    'association_nom' => $memberAccount->member && $memberAccount->member->association ? $memberAccount->member->association->nom : null,
                    'role' => 'membre',
                ] : null,
            ],
            'adminAssociation' => [
                'active' => $adminAssociationActif,
                'association_id' => $activeAssociation?->id,
                'association_nom' => $activeAssociation?->nom,
                'associations' => $superAdminAssociations,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'appName' => fn () => ParametrePlateforme::valeur('app_nom', config('app.name', 'Tontine')),
            'appLogo' => fn () => ($logo = ParametrePlateforme::valeur('app_logo')) ? asset('storage/'.ltrim($logo, '/')) : null,
        ];
    }
}
