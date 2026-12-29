<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Association\Models\Association;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vérifie que le Super Administrateur a sélectionné une association active
 * (active_association_id en session) avant d'accéder aux opérations d'une association.
 */
class EnsureAssociationContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if ($request->hasSession() && $request->session()->get('active_space') === 'membre') {
            abort(403, 'Choisissez l’espace Gestion dans « Mes associations » pour administrer une association.');
        }

        $isSuperAdmin = method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin();
        $isPlatformAdmin = method_exists($user, 'isPlatformAdmin') && $user->isPlatformAdmin();

        if (! $isSuperAdmin && ! $isPlatformAdmin) {
            return $next($request);
        }

        if ($isPlatformAdmin && $request->is('modules/gestionnaire*')) {
            return $next($request);
        }

        if ($isPlatformAdmin
            && ! $user->hasPermission('administrer_associations_plateforme')
            && ! $user->hasPermission('gerer_associations_plateforme')
        ) {
            abort(403, 'La permission administrer_associations_plateforme ou gerer_associations_plateforme est requise pour administrer une association.');
        }

        $assocId = $user->effectiveAssociationId();

        if ($assocId === null) {
            if ($request->expectsJson()) {
                abort(403, 'Veuillez sélectionner une association dans Administration Association.');
            }

            return redirect('/super-admin/administration-association')
                ->with('error', "Veuillez d'abord sélectionner une association à administrer.");
        }

        $association = Association::find($assocId);

        if (! $association) {
            if ($request->hasSession()) {
                $request->session()->forget('active_association_id');
            }

            if ($request->expectsJson()) {
                abort(403, "L'association sélectionnée n'existe plus.");
            }

            return redirect('/super-admin/administration-association')
                ->with('error', "L'association sélectionnée n'existe plus.");
        }

        return $next($request);
    }
}
