<?php

namespace App\Http\Middleware;

use App\Models\Users;
use App\Services\ActiveMemberResolver;
use App\Services\IdentitySpaceService;
use App\Support\AccountStatus;
use App\Support\LoginIdentity;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Abonnement\Services\AssociationSubscriptionAccessService;
use Modules\Association\Models\Association;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bloque l'accès aux pages protégées lorsque le compte (utilisateur ou membre)
 * n'est pas au statut "actif", lorsque l'association active est suspendue, ou
 * lorsque le contexte d'espace sélectionné n'est plus valide.
 */
class EnsureAccountIsActive
{
    public function __construct(
        private readonly AssociationSubscriptionAccessService $subscriptionAccess,
        private readonly IdentitySpaceService $identitySpaces,
        private readonly ActiveMemberResolver $activeMembers,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $guards = $this->requiredGuards($request);

        // Les pages publiques (login, landing, inscription...) ne sont pas concernées.
        if (empty($guards)) {
            return $next($request);
        }

        if (! in_array('web', $guards, true)
            && in_array('member', $guards, true)
            && $request->hasSession()
            && $request->session()->get(IdentitySpaceService::SESSION_SPACE) === 'membre'
        ) {
            $webUser = Auth::guard('web')->user();
            if ($webUser instanceof Users) {
                return $this->checkWebUserMemberSpaceAccess($request, $webUser, $next);
            }
        }

        $identity = LoginIdentity::fromRequest($request);
        if ($identity !== null) {
            $this->identitySpaces->validateActiveContext($request, $identity);
        }

        if (in_array('web', $guards, true) || in_array('auth.identity', $guards, true)) {
            $user = Auth::guard('web')->user();

            if ($user) {
                $response = $this->checkUserAccess($request, $user);
                if ($response) {
                    return $response;
                }
            }
        }

        if (in_array('sanctum', $guards, true)) {
            $user = $request->user('sanctum');

            if ($user instanceof Users) {
                $response = $this->checkUserAccess($request, $user);
                if ($response) {
                    return $response;
                }
            }
        }

        if (in_array('member', $guards, true) || in_array('auth.identity', $guards, true)) {
            $account = Auth::guard('member')->user();

            if ($account) {
                $response = $this->checkMemberAccountAccess($request, $account);
                if ($response) {
                    return $response;
                }
            }
        }

        return $next($request);
    }

    /**
     * Retourne la liste des guards exigés par la route courante.
     * Une route sans middleware "auth" est considérée comme publique.
     *
     * @return array<int, string>
     */
    private function requiredGuards(Request $request): array
    {
        $route = $request->route();

        if (! $route) {
            return [];
        }

        $guards = [];

        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            if (preg_match('/^auth(?::(.+))?$/', $middleware, $matches)) {
                $guards = ! empty($matches[1])
                    ? array_map('trim', explode(',', $matches[1]))
                    : [config('auth.defaults.guard', 'web')];
            } elseif ($middleware === 'auth.identity') {
                $guards[] = 'auth.identity';
            }
        }

        return array_values(array_unique($guards));
    }

    private function checkUserAccess(Request $request, Users $user): ?Response
    {
        $routeName = $request->route()?->getName();
        $association = $this->activeAssociation($request, $user);

        $subscriptionExpired = $this->subscriptionAccess->isExpired($association);
        if ($subscriptionExpired) {
            if (! $this->subscriptionAccess->canRecover($user)) {
                return $this->denyOrLeaveContext($request, $user, AccountStatus::suspendedMessage());
            }

            if (! in_array($routeName, ['abonnement.index', 'abonnement.souscrire'], true)) {
                if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                    return response()->json([
                        'message' => 'Votre abonnement a expiré. Vous devez le renouveler pour continuer.',
                        'redirect' => route('abonnement.index'),
                    ], 403);
                }

                return redirect()->route('abonnement.index');
            }
        } elseif (AccountStatus::isAssociationSuspended($association)) {
            return $this->denyOrLeaveContext($request, $user, AccountStatus::suspendedMessage());
        }

        if (! AccountStatus::isUserAllowed($user)) {
            return $this->denyOrLeaveContext($request, $user, AccountStatus::denialMessage());
        }

        if (! AccountStatus::isRoleAllowed($user)) {
            return $this->denyOrLeaveContext($request, $user, AccountStatus::roleSuspendedMessage());
        }

        return null;
    }

    private function checkWebUserMemberSpaceAccess(Request $request, Users $user, Closure $next): Response
    {
        if (! AccountStatus::isUserAllowed($user)) {
            return $this->deny($request, AccountStatus::denialMessage());
        }

        $associationId = $request->session()->get(IdentitySpaceService::SESSION_ASSOCIATION)
            ?? $request->session()->get(ActiveMemberResolver::SESSION_KEY);
        $member = $this->activeMembers->resolve(
            LoginIdentity::fromUser($user),
            $associationId !== null ? (int) $associationId : null
        );
        $association = $member?->association_id !== null ? Association::find($member->association_id) : null;

        $valid = $member !== null
            && AccountStatus::isMemberAllowed($member)
            && $association !== null
            && ! AccountStatus::isAssociationSuspended($association)
            && ! $this->subscriptionAccess->isExpired($association);

        if (! $valid) {
            $this->identitySpaces->clear($request);
            $message = "L'espace membre demandé n'est plus disponible pour cette association. Veuillez sélectionner un autre espace.";

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $message, 'redirect' => route('identity.spaces')], 403);
            }

            return redirect()->route('identity.spaces')->with('error', $message);
        }

        return $next($request);
    }

    private function checkMemberAccountAccess(Request $request, $account): ?Response
    {
        if ($account->deactivated_at !== null || $account->merged_into_id !== null || ! $account->actif) {
            return $this->deny($request, AccountStatus::denialMessage());
        }

        $identity = LoginIdentity::fromMemberAccount($account);
        $selectedAssociationId = $request->session()->get(ActiveMemberResolver::SESSION_KEY);

        if ($selectedAssociationId !== null) {
            $member = $this->activeMembers->resolve($identity, (int) $selectedAssociationId);
            if (! $member) {
                return $this->deny($request, AccountStatus::denialMessage());
            }

            $association = Association::find($member->association_id);
            if ($this->subscriptionAccess->isExpired($association) || AccountStatus::isAssociationSuspended($association)) {
                return $this->deny($request, AccountStatus::suspendedMessage());
            }

            if (! AccountStatus::isMemberAllowed($member)) {
                return $this->deny($request, AccountStatus::denialMessage());
            }

            return null;
        }

        $available = $this->activeMembers->availableMembers($identity);
        if ($available->isEmpty()) {
            return $this->deny($request, AccountStatus::denialMessage());
        }

        $hasNonExpiredAssociation = $available->contains(function ($member) {
            $association = Association::find($member->association_id);

            return ! $this->subscriptionAccess->isExpired($association)
                && ! AccountStatus::isAssociationSuspended($association);
        });

        if (! $hasNonExpiredAssociation) {
            return $this->deny($request, AccountStatus::suspendedMessage());
        }

        return null;
    }

    private function activeAssociation(Request $request, Users $user): ?Association
    {
        $effectiveId = $user->effectiveAssociationId();
        $enEspaceMembre = $request->hasSession()
            && $request->session()->get(IdentitySpaceService::SESSION_SPACE) === 'membre';
        $sessionId = $request->hasSession() && ! $enEspaceMembre
            ? $request->session()->get(IdentitySpaceService::SESSION_ASSOCIATION)
            : null;

        return Association::find($sessionId ?? $effectiveId);
    }

    private function denyOrLeaveContext(Request $request, Users $user, string $message): Response
    {
        if (! $this->isSecondaryAssociationContext($request, $user)) {
            return $this->deny($request, $message);
        }

        $this->identitySpaces->clear($request);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'redirect' => route('identity.spaces')], 403);
        }

        return redirect()->route('identity.spaces')->with('error', $message);
    }

    private function isSecondaryAssociationContext(Request $request, Users $user): bool
    {
        if ($user->association_id === null || ! $request->hasSession()) {
            return false;
        }

        $sessionAssociationId = $request->session()->get(IdentitySpaceService::SESSION_ASSOCIATION);

        return $sessionAssociationId !== null
            && (int) $sessionAssociationId !== (int) $user->association_id
            && $user->effectiveAssociationId() === (int) $sessionAssociationId;
    }

    private function deny(Request $request, string $message): Response
    {
        Auth::guard('web')->logout();
        Auth::guard('member')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message], 403);
        }

        return redirect()->route('login')->with('error', $message);
    }
}
