<?php

namespace Modules\SuperAdmin\Http\Middleware;

use App\Support\AccountStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');

        if (! $user) {
            abort(401);
        }

        abort_unless($user->isSuperAdmin() && AccountStatus::isUserAllowed($user), 403,
            'Accès réservé au Super Administrateur de la plateforme.');

        return $next($request);
    }
}
