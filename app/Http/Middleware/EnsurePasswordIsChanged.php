<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordIsChanged
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('mfa/*')) {
            return $next($request);
        }

        $user = Auth::guard('web')->user() ?? Auth::guard('member')->user();

        if ($user && $user->force_password_change) {
            if (! $user->temporary_password_expires_at || $user->temporary_password_expires_at->isPast()) {
                Auth::guard('web')->logout();
                Auth::guard('member')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')
                    ->with('error', 'Votre mot de passe temporaire a expiré. Demandez-en un nouveau par e-mail.');
            }

            // Permettre uniquement l'accès à la page de changement obligatoire, la route de soumission et la déconnexion
            $allowedRoutes = [
                'password.change-required',
                'password.change-required.update',
                'logout',
            ];

            $currentRoute = $request->route() ? $request->route()->getName() : null;

            if (! in_array($currentRoute, $allowedRoutes, true) && ! $request->is('mot-de-passe-obligatoire*') && ! $request->is('logout')) {
                if ($request->wantsJson()) {
                    return response()->json([
                        'force_password_change' => true,
                        'message' => 'Veuillez changer votre mot de passe temporaire pour continuer.',
                        'redirect' => '/mot-de-passe-obligatoire',
                    ], 403);
                }

                return redirect()->route('password.change-required');
            }
        }

        return $next($request);
    }
}
