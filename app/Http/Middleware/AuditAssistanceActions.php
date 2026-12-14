<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Association\Models\AuditLog;
use Symfony\Component\HttpFoundation\Response;

/**
 * Journalisation exhaustive du mode assistance.
 *
 * Toutes les requêtes effectuées par un Super Administrateur en mode
 * assistance sont tracées : association, type d'assistance, autorisation,
 * méthode HTTP, action (route), horodatage et statut de la réponse.
 */
class AuditAssistanceActions
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();

        if ($user && method_exists($user, 'isInAssistanceMode') && $user->isInAssistanceMode()) {
            $autorisation = method_exists($user, 'assistanceAuthorization')
                ? $user->assistanceAuthorization()
                : null;

            AuditLog::create([
                'association_id' => $user->effectiveAssociationId(),
                'user_id' => $user->id,
                'action' => 'action_assistance',
                'model_type' => 'Assistance',
                'model_id' => $autorisation?->id,
                'nouvelles_valeurs' => [
                    'methode' => $request->method(),
                    'route' => $request->route()?->getName(),
                    'url' => '/'.ltrim($request->path(), '/'),
                    'super_admin_id' => $user->id,
                    'super_admin_nom' => $user->name,
                    'association_id' => $user->effectiveAssociationId(),
                    'autorisation_assistance_id' => $autorisation?->id,
                    'type_assistance' => $user->assistanceType(),
                    'type_libelle' => $autorisation?->libelleType(),
                    'action' => $request->route()?->getName() ?? $request->path(),
                    'horodatage' => now()->toIso8601String(),
                    'statut_http' => $response->getStatusCode(),
                ],
                'ip_address' => $request->ip(),
            ]);
        }

        return $response;
    }
}
