<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Association\Models\AuditLog;
use Symfony\Component\HttpFoundation\Response;

/**
 * Journalisation exhaustive des opérations effectuées par le Super Administrateur
 * dans le module « Administration Association » (sous sa propre identité).
 */
class AuditAssistanceActions
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();

        if (
            $user
            && method_exists($user, 'isAdministeringAssociation')
            && $user->isAdministeringAssociation()
            && ! $request->isMethodSafe()
        ) {
            $assocId = $user->effectiveAssociationId();

            AuditLog::create([
                'association_id' => $assocId,
                'user_id' => $user->id,
                'action' => 'action_administration_association',
                'model_type' => 'AdministrationAssociation',
                'model_id' => $assocId,
                'nouvelles_valeurs' => [
                    'utilisateur_id' => $user->id,
                    'utilisateur_nom' => $user->name,
                    'utilisateur_email' => $user->email,
                    'role' => 'Super Administrateur',
                    'association_id' => $assocId,
                    'methode' => $request->method(),
                    'route' => $request->route()?->getName(),
                    'url' => '/'.ltrim($request->path(), '/'),
                    'horodatage' => now()->toIso8601String(),
                    'statut_http' => $response->getStatusCode(),
                    'donnees' => $request->except(['password', 'password_confirmation', 'old_password', '_token']),
                ],
                'ip_address' => $request->ip(),
            ]);
        }

        return $response;
    }
}
