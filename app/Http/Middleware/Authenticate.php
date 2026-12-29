<?php

namespace App\Http\Middleware;

use App\Models\Users;
use App\Services\ActiveMemberResolver;
use App\Services\IdentitySpaceService;
use App\Support\AccountStatus;
use App\Support\LoginIdentity;
use Illuminate\Auth\Middleware\Authenticate as BaseAuthenticate;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Modules\Abonnement\Services\AssociationSubscriptionAccessService;
use Modules\Association\Models\Association;

/**
 * Authentification principale : conserve la priorité des guards fournis et
 * autorise un compte « Users » (guard web) à ouvrir une route « auth:member »
 * uniquement lorsque son espace actif est explicitement « membre » et que son
 * rattachement membre dans l'association active est valide.
 */
class Authenticate extends BaseAuthenticate
{
    /**
     * @param  Request  $request
     * @param  array<int, string>  $guards
     */
    protected function authenticate($request, array $guards): void
    {
        $effectiveGuards = empty($guards) ? [null] : $guards;

        if (in_array('member', $effectiveGuards, true)
            && ! in_array('web', $effectiveGuards, true)
            && $request instanceof Request
            && $this->estUtilisateurWebEnEspaceMembre($request)
        ) {
            if ($this->canUseWebUserInMemberSpace($request)) {
                $this->auth->shouldUse('web');

                return;
            }

            // Authenticate est exécuté par SortedMiddleware avant EnsureAccountIsActive
            // (append du groupe web). Si le contexte membre d'un utilisateur web connecté
            // devient invalide, on nettoie la session et on le renvoie au sélecteur
            // d'espaces sans déconnecter son guard web.
            app(IdentitySpaceService::class)->clear($request);

            $message = "L'espace membre demandé n'est plus disponible pour cette association. Veuillez sélectionner un autre espace.";

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                throw new HttpResponseException(response()->json([
                    'message' => $message,
                    'redirect' => route('identity.spaces'),
                ], 403));
            }

            throw new HttpResponseException(
                redirect()->route('identity.spaces')->with('error', $message)
            );
        }

        foreach ($effectiveGuards as $guard) {
            if ($this->auth->guard($guard)->check()) {
                $this->auth->shouldUse($guard);

                return;
            }
        }

        $this->unauthenticated($request, $guards);
    }

    private function estUtilisateurWebEnEspaceMembre(Request $request): bool
    {
        return $request->hasSession()
            && $request->session()->get(IdentitySpaceService::SESSION_SPACE) === 'membre'
            && $this->auth->guard('web')->user() instanceof Users;
    }

    private function canUseWebUserInMemberSpace(Request $request): bool
    {
        if (! $this->estUtilisateurWebEnEspaceMembre($request)) {
            return false;
        }

        /** @var Users $user */
        $user = $this->auth->guard('web')->user();
        if (! $user instanceof Users || ! AccountStatus::isUserAllowed($user)) {
            return false;
        }

        $associationId = $request->session()->get(IdentitySpaceService::SESSION_ASSOCIATION)
            ?? $request->session()->get(ActiveMemberResolver::SESSION_KEY);
        $member = app(ActiveMemberResolver::class)->resolve(
            LoginIdentity::fromUser($user),
            $associationId !== null ? (int) $associationId : null
        );

        if (! $member) {
            return false;
        }

        $association = Association::find($member->association_id);

        return $association !== null
            && ! AccountStatus::isAssociationSuspended($association)
            && ! app(AssociationSubscriptionAccessService::class)->isExpired($association);
    }
}
