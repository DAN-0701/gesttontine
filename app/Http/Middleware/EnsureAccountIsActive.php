<?php

namespace App\Http\Middleware;

use App\Models\Users;
use App\Support\AccountStatus;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Abonnement\Services\AssociationSubscriptionAccessService;
use Modules\Members\Models\members;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bloque l'accès aux pages protégées lorsque le compte (utilisateur ou membre)
 * n'est pas au statut "actif", ou lorsque l'association est suspendue.
 */
class EnsureAccountIsActive
{
    public function __construct(
        private readonly AssociationSubscriptionAccessService $subscriptionAccess
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $guards = $this->requiredGuards($request);

        // Les pages publiques (login, landing, inscription...) ne sont pas concernées.
        if (empty($guards)) {
            return $next($request);
        }

        if (in_array('web', $guards, true)) {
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

        if (in_array('member', $guards, true)) {
            $account = Auth::guard('member')->user();

            if ($account) {
                $member = members::withoutGlobalScopes()->find($account->member_id);

                if (! $member) {
                    return $this->deny($request, AccountStatus::denialMessage());
                }

                if ($this->subscriptionAccess->isExpired($member->association)
                    || AccountStatus::isAssociationSuspended($member->association)
                ) {
                    return $this->deny($request, AccountStatus::suspendedMessage());
                }

                if (! $account->actif || ! AccountStatus::isMemberAllowed($member)) {
                    return $this->deny($request, AccountStatus::denialMessage());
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
            }
        }

        return array_values(array_unique($guards));
    }

    private function checkUserAccess(Request $request, Users $user): ?Response
    {
        $routeName = $request->route()?->getName();

        $subscriptionExpired = $this->subscriptionAccess->isExpired($user->association);
        if ($subscriptionExpired) {
            if (! $this->subscriptionAccess->canRecover($user)) {
                return $this->deny($request, AccountStatus::suspendedMessage());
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
        } elseif (AccountStatus::isAssociationSuspended($user->association)) {
            return $this->deny($request, AccountStatus::suspendedMessage());
        }

        if (! AccountStatus::isUserAllowed($user)) {
            return $this->deny($request, AccountStatus::denialMessage());
        }

        if (! AccountStatus::isRoleAllowed($user)) {
            return $this->deny($request, AccountStatus::roleSuspendedMessage());
        }

        return null;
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
