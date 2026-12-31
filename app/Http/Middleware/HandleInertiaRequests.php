<?php

namespace App\Http\Middleware;

use App\Services\ActiveMemberResolver;
use App\Services\IdentitySpaceService;
use App\Support\LoginIdentity;
use App\Support\PlatformNavigation;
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
        $enEspaceMembreUsers = $user !== null
            && ! $memberAccount
            && $request->hasSession()
            && $request->session()->get(IdentitySpaceService::SESSION_SPACE) === 'membre';

        // Contexte « Administration Association » du Super Administrateur / Admin Plateforme.
        $isSuperAdmin = ! $enEspaceMembreUsers && $user && method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin();
        $isPlatformAdmin = ! $enEspaceMembreUsers && $user && method_exists($user, 'isPlatformAdmin') && $user->isPlatformAdmin();
        $activeAssociationId = ($isSuperAdmin || $isPlatformAdmin)
            ? $request->session()->get('active_association_id')
            : null;
        $activeAssociation = $activeAssociationId
            ? Association::find((int) $activeAssociationId)
            : null;
        $adminAssociationActif = $activeAssociation !== null;
        $superAdminAssociations = ($isSuperAdmin || ($isPlatformAdmin && $user->hasPermission('gerer_associations_plateforme')))
            ? Association::query()->orderBy('nom')->get(['id', 'nom', 'statut'])
            : collect();

        $identity = LoginIdentity::fromRequest($request);
        $activeMember = null;
        if ($enEspaceMembreUsers) {
            $activeMember = app(ActiveMemberResolver::class)->resolve(
                LoginIdentity::fromUser($user),
                $request->session()->get(IdentitySpaceService::SESSION_ASSOCIATION)
                    ? (int) $request->session()->get(IdentitySpaceService::SESSION_ASSOCIATION)
                    : null
            );
            $activeMember?->loadMissing('association');
        } elseif ($memberAccount) {
            $activeMember = app(ActiveMemberResolver::class)->resolve(
                LoginIdentity::fromMemberAccount($memberAccount),
                $request->session()->get(IdentitySpaceService::SESSION_ASSOCIATION)
                    ? (int) $request->session()->get(IdentitySpaceService::SESSION_ASSOCIATION)
                    : null
            );
            $activeMember?->loadMissing('association');
        }

        $identitySpaces = $identity
            ? app(IdentitySpaceService::class)->spaces($identity)->values()
            : collect();

        $authUserPayload = null;
        $authMemberPayload = null;

        if ($enEspaceMembreUsers) {
            $authMemberPayload = $activeMember ? [
                'id' => $activeMember->id,
                'member_id' => $activeMember->id,
                'login' => $user->email,
                'name' => trim($activeMember->prenom.' '.$activeMember->nom),
                'nom' => $activeMember->nom,
                'prenom' => $activeMember->prenom,
                'email' => $activeMember->email ?: $user->email,
                'telephone' => $activeMember->telephone,
                'adresse' => $activeMember->adresse,
                'association_id' => $activeMember->association_id,
                'association_nom' => $activeMember->association?->nom,
                'verification_documentaire_statut' => $activeMember->verification_documentaire_statut,
                'role' => 'membre',
            ] : null;
        } elseif ($user) {
            $authUserPayload = [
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
                'is_platform_admin' => $isPlatformAdmin,
                'is_administering_association' => $adminAssociationActif,
                'is_association_admin' => method_exists($user, 'isAssociationAdmin') ? $user->isAssociationAdmin() : ($user->role === 'administrateur'),
                'home_path' => method_exists($user, 'homePath') ? $user->homePath() : '/dashboard',
                'permissions' => method_exists($user, 'getPermissionsArray')
                    ? $user->getPermissionsArray()
                    : [],
            ];
        }

        if (! $enEspaceMembreUsers && $memberAccount) {
            $authMemberPayload = [
                'id' => $memberAccount->id,
                'member_id' => $activeMember?->id ?? $memberAccount->member_id,
                'login' => $memberAccount->login,
                'name' => $activeMember ? "{$activeMember->prenom} {$activeMember->nom}" : $memberAccount->login,
                'nom' => $activeMember ? $activeMember->nom : '',
                'prenom' => $activeMember ? $activeMember->prenom : '',
                'email' => $activeMember ? $activeMember->email : $memberAccount->login,
                'telephone' => $activeMember ? $activeMember->telephone : '',
                'adresse' => $activeMember ? $activeMember->adresse : '',
                'association_id' => $activeMember?->association_id,
                'association_nom' => $activeMember?->association?->nom,
                'verification_documentaire_statut' => $activeMember?->verification_documentaire_statut,
                'role' => 'membre',
            ];
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $authUserPayload,
                'member' => $authMemberPayload,
            ],
            'identitySpaces' => [
                'spaces' => $identitySpaces,
                'active_association_id' => $request->session()->get(IdentitySpaceService::SESSION_ASSOCIATION),
                'active_space' => $request->session()->get(IdentitySpaceService::SESSION_SPACE),
            ],
            'platformNavigation' => ($isSuperAdmin || $isPlatformAdmin)
                ? PlatformNavigation::groups($user)
                : [],
            'adminAssociation' => [
                'active' => $adminAssociationActif,
                'association_id' => $activeAssociation?->id,
                'association_nom' => $activeAssociation?->nom,
                'associations' => $superAdminAssociations,
                'is_super_admin' => (bool) $isSuperAdmin,
                'role_label' => $enEspaceMembreUsers ? null : ($isSuperAdmin ? 'Super Administrateur' : 'Administrateur Plateforme'),
                'return_label' => $enEspaceMembreUsers ? null : ($isSuperAdmin ? 'Super Admin' : 'espace plateforme'),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'info' => fn () => $request->session()->get('info'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
            'appName' => fn () => ParametrePlateforme::valeur('app_nom', config('app.name', 'Tontine')),
            'appLogo' => fn () => ($logo = ParametrePlateforme::valeur('app_logo')) ? asset('storage/'.ltrim($logo, '/')) : null,
        ];
    }
}
