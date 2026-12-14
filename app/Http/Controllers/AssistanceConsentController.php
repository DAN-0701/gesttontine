<?php

namespace App\Http\Controllers;

use App\Support\AssistanceService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Association\Models\DemandeAssistance;
use Modules\Association\Models\ParametrePlateforme;

class AssistanceConsentController extends Controller
{
    /**
     * Page de confirmation ouverte depuis l'email sécurisé.
     */
    public function show(Request $request, DemandeAssistance $demande)
    {
        $user = $request->user();

        if (! $user || ! $user->isAssociationAdmin()) {
            abort(403, "Seul un administrateur de l'association peut répondre à cette demande.");
        }

        if ((int) $user->association_id !== (int) $demande->association_id) {
            abort(403, 'Cette demande concerne une autre association.');
        }

        $decision = $request->query('decision');
        if (! in_array($decision, ['accepter', 'refuser'], true)) {
            $decision = 'accepter';
        }

        $service = app(AssistanceService::class);

        return Inertia::render('Assistance/Consentement', [
            'demande' => $demande->load(['association', 'superAdmin', 'repondeur', 'autorisation']),
            'decision' => $decision,
            'acceptUrl' => $service->urlReponse($demande, 'accepter'),
            'refuseUrl' => $service->urlReponse($demande, 'refuser'),
            'dureeHeures' => ParametrePlateforme::dureeAssistanceHeures(),
        ]);
    }

    /**
     * Enregistrement de la réponse (acceptation ou refus).
     */
    public function repondre(Request $request, DemandeAssistance $demande)
    {
        $user = $request->user();

        if (! $user || ! $user->isAssociationAdmin()) {
            abort(403, "Seul un administrateur de l'association peut répondre à cette demande.");
        }

        if ((int) $user->association_id !== (int) $demande->association_id) {
            abort(403, 'Cette demande concerne une autre association.');
        }

        $validated = $request->validate([
            'decision' => 'required|in:accepter,refuser',
            'commentaire' => 'nullable|string|max:1000',
        ]);

        $resultat = app(AssistanceService::class)->repondre(
            $demande,
            $user,
            $validated['decision'] === 'accepter',
            $validated['commentaire'] ?? null,
        );

        return redirect('/administration/assistance')
            ->with($resultat['ok'] ? 'success' : 'error', $resultat['message']);
    }
}
