<?php

namespace App\Http\Middleware;

use App\Support\LoginIdentity;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authentifie une identité de connexion unique, quel que soit le guard
 * (utilisateur plateforme/gestion ou compte membre participant).
 */
class EnsureIdentityAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        if (LoginIdentity::fromRequest($request) !== null) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => 'Non authentifié'], 401);
        }

        return redirect()->route('login');
    }
}
