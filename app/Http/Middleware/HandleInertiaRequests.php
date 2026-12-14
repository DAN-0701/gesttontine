<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Middleware;
use Modules\Association\Models\Association;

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

        // Contexte d'assistance sécurisé du Super Administrateur.
        $assistanceAssociationId = $user && method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()
            ? $request->session()->get('assistance_association_id')
            : null;
        $assistanceAssociation = $assistanceAssociationId
            ? Association::find((int) $assistanceAssociationId)
            : null;
        $assistanceAutorisation = $user && method_exists($user, 'assistanceAuthorization')
            ? $user->assistanceAuthorization()
            : null;
        $assistanceActive = $assistanceAssociation !== null
            && $assistanceAutorisation !== null
            && $assistanceAutorisation->estActive();
        // Le contexte de session peut survivre à l'expiration/révocation de
        // l'autorisation : on l'expose pour que la sortie reste toujours
        // visible et utilisable, même dans ce cas.
        $assistanceContextActif = $assistanceAssociation !== null;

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
                    'association_nom' => $user->association ? $user->association->nom : $assistanceAssociation?->nom,
                    'is_super_admin' => method_exists($user, 'isSuperAdmin') ? $user->isSuperAdmin() : ($user->association_id === null),
                    'is_assistance_mode' => $assistanceActive,
                    'is_assistance_read_only' => $assistanceActive
                        && method_exists($user, 'isAssistanceReadOnly')
                        && $user->isAssistanceReadOnly(),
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
            'assistance' => [
                'active' => $assistanceActive,
                'context_actif' => $assistanceContextActif,
                'association_id' => $assistanceContextActif ? $assistanceAssociation?->id : null,
                'association_nom' => $assistanceContextActif ? $assistanceAssociation?->nom : null,
                'autorisation_id' => $assistanceActive ? $assistanceAutorisation?->id : null,
                'type' => $assistanceActive ? $assistanceAutorisation?->type_assistance : null,
                'type_libelle' => $assistanceActive ? $assistanceAutorisation?->libelleType() : null,
                'is_read_only' => $assistanceActive ? $assistanceAutorisation?->estLectureSeule() : false,
                'expires_at' => $assistanceContextActif
                    ? $assistanceAutorisation?->date_expiration?->toIso8601String()
                    : null,
                'started_at' => $assistanceContextActif
                    ? $request->session()->get('assistance_started_at')
                    : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
