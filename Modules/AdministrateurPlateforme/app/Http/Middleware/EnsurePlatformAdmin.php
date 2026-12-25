<?php

namespace Modules\AdministrateurPlateforme\Http\Middleware;

use App\Support\AccountStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');

        if (! $user) {
            abort(401);
        }

        abort_unless($user->isPlatformAdmin() && AccountStatus::isUserAllowed($user), 403,
            'Accès réservé à l’Administrateur plateforme désigné par le Super Administrateur.');

        return $next($request);
    }
}
