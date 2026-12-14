<?php

namespace App\Http\Middleware;

use App\Support\AssistanceService;
use Closure;
use Illuminate\Http\Request;
use Modules\Association\Models\Association;
use Symfony\Component\HttpFoundation\Response;

/**
 * Contexte d'association et contrôle du mode assistance sécurisé.
 *
 * Un Super Administrateur ne peut agir sur une association que si une
 * autorisation temporaire a été accordée par cette association. En lecture
 * seule, seules les consultations (GET/HEAD/OPTIONS) sont permises.
 */
class EnsureAssociationContext
{
    public function __construct(private AssistanceService $assistance) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! method_exists($user, 'isSuperAdmin') || ! $user->isSuperAdmin()) {
            return $next($request);
        }

        $assocId = $user->effectiveAssociationId();

        if ($assocId === null) {
            abort(403, "Le Super Administrateur doit disposer d'une autorisation d'assistance acceptée avant d'accéder aux opérations d'une association.");
        }

        $association = Association::find($assocId);

        if (! $association) {
            $this->quitterSession($request);

            abort(403, "L'association assistée n'existe plus. Le mode assistance a été réinitialisé.");
        }

        $autorisation = $this->assistance->autorisationValide(
            $user->assistanceAuthorizationId(),
            $assocId,
        );

        if (! $autorisation || (int) $autorisation->super_admin_id !== (int) $user->id) {
            $this->quitterSession($request);

            abort(403, "Votre autorisation d'assistance est expirée, révoquée ou inexistante. Une nouvelle demande doit être acceptée par l'association.");
        }

        if ($autorisation->estLectureSeule() && ! $request->isMethodSafe()) {
            abort(403, 'Mode assistance en lecture seule : la création, la modification et la suppression sont interdites.');
        }

        return $next($request);
    }

    private function quitterSession(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget([
                'assistance_association_id',
                'assistance_autorisation_id',
                'assistance_type',
                'assistance_expires_at',
                'assistance_started_at',
            ]);
        }
    }
}
