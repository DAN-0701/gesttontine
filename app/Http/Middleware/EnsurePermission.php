<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vérifie que l'utilisateur connecté possède au moins une des permissions
 * demandées. Le Super Administrateur et l'administrateur de l'association
 * disposent de tous les droits.
 *
 * Usage : ->middleware('permission:voir_cycles')
 *         ->middleware('permission:voir_roles,gerer_roles') // OR
 */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = Auth::guard('web')->user() ?? $request->user();

        if (! $user) {
            abort(401);
        }

        // Un espace « Membre participant » explicitement sélectionné ne peut
        // pas accéder aux opérations de gestion sans rebascule volontaire.
        if ($request->hasSession() && $request->session()->get('active_space') === 'membre') {
            abort(403, 'Choisissez l’espace Gestion dans « Mes associations » pour accéder à cette fonction.');
        }

        if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            return $next($request);
        }

        // hasPermission() applique les verrouillages locked_by_superadmin avant
        // d'accorder les droits de l'administrateur d'association : on ne court-circuite
        // plus ce contrôle, sinon une révocation du Super Admin serait contournée.
        if (method_exists($user, 'hasPermission')) {
            foreach ($permissions as $permission) {
                if ($user->hasPermission($permission)) {
                    return $next($request);
                }
            }
        }

        abort(403, "Action non autorisée : permission '".implode(' ou ', $permissions)."' requise.");
    }
}
