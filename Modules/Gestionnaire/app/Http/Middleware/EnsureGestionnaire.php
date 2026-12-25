<?php

namespace Modules\Gestionnaire\Http\Middleware;

use App\Support\AccountStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureGestionnaire
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');

        if (! $user) {
            abort(401);
        }

        abort_unless($user->isGestionnaire() && AccountStatus::isUserAllowed($user), 403,
            'Accès réservé au Gestionnaire d’association.');

        return $next($request);
    }
}
