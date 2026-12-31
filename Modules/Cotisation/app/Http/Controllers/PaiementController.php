<?php

namespace Modules\Cotisation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\ActiveMemberResolver;
use App\Support\AccountStatus;
use App\Support\LoginIdentity;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\Caution;
use Modules\Association\Models\MoyenPaiement;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cotisation\Models\Paiements;
use Modules\Cotisation\Services\CautionService;
use Modules\Cycle\Models\cycle as Cycle;
use Modules\Gestionnaire\Models\Notification;
use Modules\Members\Models\members;

class PaiementController extends Controller
{
    private function canRecordManualPayment($user): bool
    {
        if (! $user) {
            return false;
        }
        if (method_exists($user, 'hasPermission')) {
            return $user->hasPermission('enregistrer_paiement_manuel') || $user->hasPermission('enregistrer_paiement');
        }

        return false;
    }

    /**
     * Symbole de la devise figée dans le cycle (repli FCFA historique).
     */
    private function deviseSymbole(?Cycle $cycle): string
    {
        if (! $cycle) {
            return 'FCFA';
        }

        $cycle->loadMissing('devise');

        return $cycle->devise_symbole
            ?: ($cycle->devise?->symbole
                ?: ($cycle->devise_code ?: ($cycle->devise?->code_devise ?: 'FCFA')));
    }

    /**
     * Afficher le formulaire de paiement (Image 08)
     */
    public function create(Cotisation $cotisation)
    {
        $user = Auth::user();
        if (! $this->canRecordManualPayment($user)) {
            abort(403, "Action non autorisée : permission 'enregistrer_paiement_manuel' requise.");
        }

        $cotisation->load(['membre', 'tour.cycle.devise', 'paiements']);
        $assocId = $user?->effectiveAssociationId() ?? $cotisation->tour?->cycle?->association_id;
        $moyensPaiement = MoyenPaiement::actifsPourAssociation($assocId, 'manuel');
        $cycle = $cotisation->tour?->cycle;

        return Inertia::render('Paiements/Create', [
            'cotisation' => [
                'id' => $cotisation->id,
                'montant_attendu' => $cotisation->montant_attendu,
                'montant_paye' => $cotisation->montant_paye,
                'reste_du' => max(0, $cotisation->montant_attendu - $cotisation->montant_paye),
                'membre' => $cotisation->membre ? $cotisation->membre->prenom.' '.$cotisation->membre->nom : '',
                'tour_numero' => $cotisation->tour ? $cotisation->tour->numero : null,
                'date_echeance' => $cotisation->tour ? $cotisation->tour->date_prevue : null,
                'paiements' => $cotisation->paiements,
            ],
            'devise' => [
                'code' => $cycle?->devise_code ?: $cycle?->devise?->code_devise,
                'symbole' => $this->deviseSymbole($cycle),
            ],
            'moyensPaiement' => $moyensPaiement,
        ]);
    }

    /**
     * Enregistrer un paiement
     */
    public function store(Request $request)
    {
        $user = Auth::user();
        if (! $this->canRecordManualPayment($user)) {
            if ($request->wantsJson()) {
                return response()->json(['error' => "Action non autorisée : permission 'enregistrer_paiement_manuel' requise."], 403);
            }
            abort(403, "Action non autorisée : permission 'enregistrer_paiement_manuel' requise.");
        }

        $data = $request->validate([
            'cotisation_id' => 'required|exists:cotisations,id',
            'montant' => 'required|numeric|min:1',
            'mode' => 'nullable|string',
            'moyen_paiement_id' => 'nullable|exists:moyens_paiement,id',
            'date_paiement' => 'nullable|date',
            'date' => 'nullable|date',
            'reference' => 'nullable|string',
            'commentaire' => 'nullable|string',
        ]);

        $cotisationCheck = Cotisation::with(['tour.cycle', 'membre'])->findOrFail($data['cotisation_id']);
        if ($cotisationCheck->membre && ($blockMsg = AccountStatus::memberFinancialBlockMessage($cotisationCheck->membre))) {
            if ($request->wantsJson()) {
                return response()->json(['message' => $blockMsg], 422);
            }

            return back()->with('error', $blockMsg);
        }
        $assocId = $user?->effectiveAssociationId() ?? $cotisationCheck->tour?->cycle?->association_id;

        if ($user?->effectiveAssociationId() !== null
            && (int) $cotisationCheck->tour?->cycle?->association_id !== (int) $user->effectiveAssociationId()
        ) {
            abort(403, 'Cette cotisation appartient à une autre association.');
        }

        $moyen = null;
        if (! empty($data['moyen_paiement_id'])) {
            $moyen = MoyenPaiement::actifsPourAssociation($assocId, 'manuel')
                ->firstWhere('id', (int) $data['moyen_paiement_id']);
            if (! $moyen) {
                return back()->withErrors(['moyen_paiement_id' => 'Ce moyen de paiement manuel n’est pas disponible pour cette association.']);
            }
        }
        $modeLabel = $moyen ? $moyen->nom_paiement : ($data['mode'] ?? 'Espèces');
        $deviseSymbole = $this->deviseSymbole($cotisationCheck->tour?->cycle);

        $paiement = null;
        $erreurMontant = null;

        DB::transaction(function () use ($data, $assocId, $moyen, $modeLabel, $deviseSymbole, $request, &$paiement, &$erreurMontant) {
            $cotisation = Cotisation::withoutGlobalScopes()
                ->with(['tour.cycle', 'membre'])
                ->lockForUpdate()
                ->findOrFail($data['cotisation_id']);

            $resteDu = max(0, (float) $cotisation->montant_attendu - (float) $cotisation->montant_paye);
            if ((float) $data['montant'] > $resteDu) {
                $erreurMontant = 'Le montant saisi dépasse le reste dû ('.number_format($resteDu, 0, ',', ' ')." {$deviseSymbole}).";

                return;
            }

            $paiement = Paiements::create([
                'association_id' => $assocId,
                'type_paiement' => 'normal',
                'cotisation_id' => $cotisation->id,
                'montant' => $data['montant'],
                'date_paiement' => $data['date_paiement'] ?? $data['date'] ?? now()->toDateString(),
                'mode' => $modeLabel,
                'moyen_paiement_id' => $moyen?->id,
                'reference' => $data['reference'] ?? null,
                'commentaire' => $data['commentaire'] ?? null,
                'annule' => false,
                'enregistre_par' => Auth::id(),
            ]);

            $cotisation->montant_paye += (float) $data['montant'];
            $cotisation->statut = $cotisation->montant_paye >= $cotisation->montant_attendu ? 'payee' : 'partielle';
            $cotisation->save();

            Notification::create([
                'association_id' => $assocId,
                'member_id' => $cotisation->membre_id,
                'type' => 'paiement_manuel',
                'titre' => 'Paiement enregistré',
                'message' => 'Un paiement de '.number_format($data['montant'], 0, ',', ' ')." {$deviseSymbole} ({$modeLabel}) a été enregistré pour le tour ".($cotisation->tour?->numero ?? '-').'.',
                'cycle_id' => $cotisation->tour?->cycle_id,
                'tour_id' => $cotisation->tour_id,
                'lue' => false,
            ]);

            AuditLog::create([
                'association_id' => $assocId,
                'user_id' => Auth::id(),
                'action' => 'paiement_manuel',
                'model_type' => 'Paiements',
                'model_id' => $paiement->id,
                'nouvelles_valeurs' => $paiement->toArray(),
                'ip_address' => $request->ip(),
            ]);
        });

        if ($erreurMontant !== null) {
            if ($request->wantsJson()) {
                return response()->json(['message' => $erreurMontant, 'errors' => ['montant' => [$erreurMontant]]], 422);
            }

            return back()->withErrors(['montant' => $erreurMontant]);
        }

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Paiement enregistré']);
        }

        return redirect()->back()->with('success', 'Paiement enregistré avec succès.');
    }

    /**
     * Annuler un paiement (Demande 7)
     * Le gestionnaire doit fournir un motif d'annulation.
     * La cotisation recalcule son montant_paye et revient au statut adéquat :
     * 'en_attente' ou 'partielle' si pas encore dépassée, ou 'en_retard' si date_prevue + tolérance est dépassée.
     */
    public function annuler(Request $request, Paiements $paiement)
    {
        $user = Auth::user();
        if ($user && method_exists($user, 'hasPermission')) {
            if (! $user->hasPermission('annuler_paiement')) {
                abort(403, "Action non autorisée : permission 'annuler_paiement' requise.");
            }
        } elseif ($user && $user->role === 'tresorier') {
            abort(403, 'Seul le gestionnaire peut annuler un paiement.');
        }

        $data = $request->validate([
            'motif_annulation' => 'required|string|min:3',
        ]);

        $alreadyCancelled = false;

        DB::transaction(function () use ($paiement, $data, $request, &$alreadyCancelled) {
            $lockedPaiement = Paiements::withoutGlobalScopes()->lockForUpdate()->findOrFail($paiement->id);
            if ($lockedPaiement->annule) {
                $alreadyCancelled = true;

                return;
            }

            $lockedPaiement->update([
                'annule' => true,
                'motif_annulation' => $data['motif_annulation'],
            ]);

            $cotisation = $lockedPaiement->cotisation_id
                ? Cotisation::withoutGlobalScopes()->with('tour.cycle')->lockForUpdate()->find($lockedPaiement->cotisation_id)
                : null;
            if ($cotisation) {
                $cotisation->montant_paye = max(0, (float) $cotisation->montant_paye - (float) $lockedPaiement->montant);

                $tour = $cotisation->tour;
                $cycle = $tour ? $tour->cycle : null;

                $isRetardApplicable = false;
                if ($tour && $tour->date_prevue && $cycle) {
                    $tolerance = $cycle->delai_tolerance_jours ?? 0;
                    $limite = Carbon::parse($tour->date_prevue)->addDays($tolerance);
                    $isRetardApplicable = Carbon::today()->greaterThan($limite);
                }

                if ($cotisation->montant_paye >= $cotisation->montant_attendu) {
                    $cotisation->statut = 'payee';
                } elseif ($cotisation->montant_paye > 0) {
                    $cotisation->statut = 'partielle';
                } else {
                    $cotisation->statut = $isRetardApplicable ? 'en_retard' : 'en_attente';
                }

                $cotisation->save();
            }

            AuditLog::create([
                'association_id' => $lockedPaiement->association_id,
                'user_id' => Auth::id(),
                'action' => 'annulation_paiement',
                'model_type' => 'Paiements',
                'model_id' => $lockedPaiement->id,
                'anciennes_valeurs' => [
                    'montant' => $lockedPaiement->montant,
                    'cotisation_id' => $lockedPaiement->cotisation_id,
                    'motif_annulation' => $data['motif_annulation'],
                ],
                'ip_address' => $request->ip(),
            ]);
        });

        if ($alreadyCancelled) {
            return redirect()->back()->with('error', 'Ce paiement est déjà annulé.');
        }

        return redirect()->back()->with('success', 'Paiement annulé avec succès.');
    }

    /**
     * Formulaire dédié aux paiements manuels multi-tours (membre, cycle, tour(s), montant, date, moyen, commentaire)
     */
    public function manuelForm(Request $request)
    {
        $user = Auth::user();
        if (! $this->canRecordManualPayment($user)) {
            abort(403, "Action non autorisée : permission 'enregistrer_paiement_manuel' requise.");
        }

        $assocId = $user?->effectiveAssociationId();

        $cycles = Cycle::where('statut', 'actif')
            ->with(['devise', 'membres' => fn ($q) => $q->orderBy('cycle_member.rang'), 'tours' => fn ($q) => $q->orderBy('numero'), 'tours.cotisations'])
            ->get()
            ->map(function ($c) {
                $cautions = Caution::withoutGlobalScopes()
                    ->where('cycle_id', $c->id)
                    ->get()
                    ->keyBy('member_id')
                    ->map(fn ($ca) => [
                        'montant_restant' => (float) $ca->montant_restant,
                        'statut' => $ca->statut,
                    ]);

                return [
                    'id' => $c->id,
                    'libelle' => $c->libelle,
                    'montant_cotisation' => (float) $c->montant_cotisation,
                    'devise_code' => $c->devise_code ?: $c->devise?->code_devise,
                    'devise_symbole' => $c->devise_symbole ?: ($c->devise?->symbole ?: ($c->devise?->code_devise ?: 'FCFA')),
                    'membres' => $c->membres->map(fn ($m) => [
                        'id' => $m->id,
                        'nom' => $m->prenom.' '.$m->nom,
                        'caution' => $cautions->get($m->id),
                    ]),
                    'tours' => $c->tours->map(fn ($t) => [
                        'id' => $t->id,
                        'numero' => $t->numero,
                        'date_prevue' => $t->date_prevue,
                        'statut' => $t->statut,
                        'cotisations' => $t->cotisations->map(fn ($cot) => [
                            'id' => $cot->id,
                            'membre_id' => $cot->membre_id,
                            'montant_attendu' => (float) $cot->montant_attendu,
                            'montant_paye' => (float) $cot->montant_paye,
                            'reste_du' => max(0, (float) $cot->montant_attendu - (float) $cot->montant_paye),
                            'statut' => $cot->statut,
                        ]),
                    ]),
                ];
            });

        $moyensPaiement = MoyenPaiement::actifsPourAssociation($assocId, 'manuel');

        return Inertia::render('Paiements/Manuel', [
            'cycles' => $cycles,
            'moyensPaiement' => $moyensPaiement,
            'preselected' => [
                'cycle_id' => $request->input('cycle_id'),
                'member_id' => $request->input('member_id'),
            ],
        ]);
    }

    /**
     * Enregistrement d'un paiement manuel (1 ou plusieurs tours)
     */
    public function storeManuel(Request $request)
    {
        $user = Auth::user();
        if (! $this->canRecordManualPayment($user)) {
            abort(403, "Action non autorisée : permission 'enregistrer_paiement_manuel' requise.");
        }

        $validated = $request->validate([
            'member_id' => 'required|exists:members,id',
            'cycle_id' => 'required|exists:cycles,id',
            'tour_ids' => 'required|array|min:1',
            'tour_ids.*' => 'exists:tours,id',
            'montant' => 'required|numeric|min:1',
            'date_paiement' => 'required|date',
            'moyen_paiement_id' => 'required|exists:moyens_paiement,id',
            'reference' => 'nullable|string|max:120',
            'commentaire' => 'nullable|string|max:500',
        ]);

        $cycle = Cycle::findOrFail($validated['cycle_id']);
        $assocId = $user?->effectiveAssociationId() ?? $cycle->association_id;
        if ($user?->effectiveAssociationId() !== null && (int) $cycle->association_id !== (int) $user->effectiveAssociationId()) {
            abort(403, 'Ce cycle appartient à une autre association.');
        }

        $memberModel = members::withoutGlobalScopes()->find($validated['member_id']);
        if ($memberModel && ($blockMsg = AccountStatus::memberFinancialBlockMessage($memberModel))) {
            return back()->with('error', $blockMsg);
        }

        $memberBelongs = DB::table('members')
            ->where('id', $validated['member_id'])
            ->where('association_id', $assocId)
            ->exists();
        if (! $memberBelongs) {
            return back()->withErrors(['member_id' => 'Ce membre n’appartient pas à cette association.']);
        }

        $moyen = MoyenPaiement::actifsPourAssociation($assocId, 'manuel')
            ->firstWhere('id', (int) $validated['moyen_paiement_id']);
        if (! $moyen) {
            return back()->withErrors(['moyen_paiement_id' => 'Ce moyen de paiement manuel n’est pas disponible pour cette association.']);
        }

        $uniqueTourIds = array_values(array_unique(array_map('intval', $validated['tour_ids'])));
        $validTourCount = DB::table('tours')
            ->where('cycle_id', $cycle->id)
            ->whereIn('id', $uniqueTourIds)
            ->count();
        if ($validTourCount !== count($uniqueTourIds)) {
            return back()->withErrors(['tour_ids' => 'Un ou plusieurs tours sélectionnés n’appartiennent pas à ce cycle.']);
        }

        $deviseSymbole = $this->deviseSymbole($cycle);

        DB::beginTransaction();
        try {
            $cotisations = Cotisation::withoutGlobalScopes()
                ->whereIn('tour_id', $uniqueTourIds)
                ->where('membre_id', $validated['member_id'])
                ->whereNotIn('statut', ['payee', 'paye', 'couverte_par_caution'])
                ->orderBy('tour_id', 'asc')
                ->lockForUpdate()
                ->get();

            $totalReste = $cotisations->sum(fn ($c) => max(0, (float) $c->montant_attendu - (float) $c->montant_paye));

            if ($cotisations->isEmpty() || $totalReste <= 0) {
                DB::rollBack();

                return back()->withErrors(['tour_ids' => 'Toutes les cotisations sélectionnées sont déjà réglées.']);
            }

            if ((float) $validated['montant'] > $totalReste) {
                DB::rollBack();

                return back()->withErrors(['montant' => 'Le montant dépasse le reste dû total ('.number_format($totalReste, 0, ',', ' ')." {$deviseSymbole})."]);
            }

            $montantRestantADistribuer = (float) $validated['montant'];
            $typePaiement = $cotisations->count() > 1 ? 'anticipe_partiel' : 'normal';

            foreach ($cotisations as $cotisation) {
                if ($montantRestantADistribuer <= 0) {
                    break;
                }

                $resteCot = max(0, (float) $cotisation->montant_attendu - (float) $cotisation->montant_paye);
                if ($resteCot <= 0) {
                    continue;
                }

                $aPayer = min($resteCot, $montantRestantADistribuer);

                $paiement = Paiements::create([
                    'association_id' => $assocId,
                    'type_paiement' => $typePaiement,
                    'cotisation_id' => $cotisation->id,
                    'montant' => $aPayer,
                    'date_paiement' => $validated['date_paiement'],
                    'mode' => $moyen->nom_paiement,
                    'moyen_paiement_id' => $moyen->id,
                    'reference' => $validated['reference'] ?? null,
                    'commentaire' => $validated['commentaire'] ?? null,
                    'annule' => false,
                    'enregistre_par' => Auth::id(),
                ]);

                $cotisation->montant_paye += $aPayer;
                $cotisation->statut = $cotisation->montant_paye >= $cotisation->montant_attendu ? 'payee' : 'partielle';
                $cotisation->save();

                $montantRestantADistribuer -= $aPayer;

                AuditLog::create([
                    'association_id' => $assocId,
                    'user_id' => Auth::id(),
                    'action' => 'paiement_manuel',
                    'model_type' => 'Paiements',
                    'model_id' => $paiement->id,
                    'nouvelles_valeurs' => [
                        'member_id' => $validated['member_id'],
                        'cycle_id' => $cycle->id,
                        'tour_id' => $cotisation->tour_id,
                        'montant' => $aPayer,
                        'moyen' => $moyen->nom_paiement,
                        'commentaire' => $validated['commentaire'] ?? null,
                    ],
                    'ip_address' => $request->ip(),
                ]);
            }

            Notification::create([
                'association_id' => $assocId,
                'member_id' => $validated['member_id'],
                'type' => 'paiement_manuel',
                'titre' => "Paiement manuel enregistré — {$cycle->libelle}",
                'message' => 'Un paiement manuel de '.number_format($validated['montant'], 0, ',', ' ')." {$deviseSymbole} via {$moyen->nom_paiement} a été validé pour le cycle {$cycle->libelle}.",
                'cycle_id' => $cycle->id,
                'lue' => false,
            ]);

            DB::commit();

            return redirect()->route('cycles.show', $cycle->id)->with('success', 'Paiement manuel enregistré avec succès.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'Erreur lors de l\'enregistrement : '.$e->getMessage()]);
        }
    }

    /**
     * Reçu imprimable / PDF d'un paiement (impression navigateur).
     */
    public function recu(Request $request, Paiements $paiement)
    {
        $paiement->load([
            'cotisation.membre',
            'cotisation.tour.cycle.devise',
            'cotisation.paiements' => fn ($q) => $q->where('annule', false)->orderBy('date_paiement')->orderBy('id'),
            'cotisation.paiements.moyenPaiement',
            'moyenPaiement',
            'enregistrePar',
            'association',
        ]);

        $cotisation = $paiement->cotisation;
        $cycle = $cotisation?->tour?->cycle;
        $membre = $cotisation?->membre;
        $association = $paiement->association ?: $cycle?->association;
        $assocId = $paiement->association_id ?? $cycle?->association_id;

        // Contrôle d'accès : utilisateur de la même association, super admin,
        // ou membre propriétaire du paiement.
        $webUser = Auth::guard('web')->user();
        $memberAccount = Auth::guard('member')->user();
        $enContexteMembre = $request->routeIs('membre.*')
            || ($request->hasSession() && $request->session()->get('active_space') === 'membre');

        if ($enContexteMembre) {
            $identity = LoginIdentity::fromRequest($request);
            $sessionAssociationId = $request->hasSession()
                ? $request->session()->get('active_association_id')
                : null;
            $resolvedMember = $identity
                ? app(ActiveMemberResolver::class)->resolve(
                    $identity,
                    $sessionAssociationId !== null ? (int) $sessionAssociationId : null
                )
                : null;

            if (! $membre || ! $resolvedMember || (int) $membre->id !== (int) $resolvedMember->id) {
                abort(403, 'Ce reçu ne vous appartient pas.');
            }
        } elseif ($webUser) {
            $estSuperAdmin = method_exists($webUser, 'isSuperAdmin') && $webUser->isSuperAdmin();
            if (! $estSuperAdmin && (int) $webUser->effectiveAssociationId() !== (int) $assocId) {
                abort(403, 'Ce reçu ne concerne pas votre association.');
            }
        } elseif ($memberAccount) {
            if (! $membre || (int) $membre->id !== (int) $memberAccount->member_id) {
                abort(403, 'Ce reçu ne vous appartient pas.');
            }
        } else {
            abort(403);
        }

        $paiementsCotisation = $cotisation?->paiements ?? collect();
        $montantAttendu = (float) ($cotisation?->montant_attendu ?? 0);
        // montant_paye est la source de vérité : il inclut aussi les règlements par caution.
        $totalPayeCotisation = max(
            (float) ($cotisation?->montant_paye ?? 0),
            (float) $paiementsCotisation->sum('montant')
        );
        $resteDu = max(0, $montantAttendu - $totalPayeCotisation);

        return view('recu.paiement', [
            'paiement' => $paiement,
            'cotisation' => $cotisation,
            'cycle' => $cycle,
            'membre' => $membre,
            'association' => $association,
            'autoPrint' => $request->boolean('print'),
            'totalPayeCotisation' => $totalPayeCotisation,
            'montantAttendu' => $montantAttendu,
            'resteDu' => $resteDu,
        ]);
    }

    /**
     * Utiliser la caution d'un membre pour couvrir une cotisation impayée (Permission : utiliser_caution)
     * Ne crée PAS de ligne dans paiements : trace dans utilisations_caution.
     */
    public function utiliserCaution(Request $request, Cotisation $cotisation)
    {
        $user = Auth::user();
        if ($user && method_exists($user, 'hasPermission') && ! $user->hasPermission('utiliser_caution')) {
            abort(403, "Action non autorisée : permission 'utiliser_caution' requise.");
        }

        $cotisation->loadMissing('membre');
        if ($cotisation->membre && ($blockMsg = AccountStatus::memberFinancialBlockMessage($cotisation->membre))) {
            return redirect()->back()->with('error', $blockMsg);
        }

        $result = (new CautionService)->utiliserPourCotisation(
            $cotisation,
            Auth::id(),
            $request->input('motif'),
            $request->ip()
        );

        if (! $result['ok']) {
            return redirect()->back()->with('error', $result['message']);
        }

        return redirect()->back()->with('success', $result['message']);
    }

    /**
     * Payer une ou plusieurs cotisations via la caution (manuel, par un utilisateur autorisé).
     */
    public function payerParCaution(Request $request)
    {
        $user = Auth::user();
        if ($user && method_exists($user, 'hasPermission') && ! $user->hasPermission('utiliser_caution')) {
            abort(403, "Action non autorisée : permission 'utiliser_caution' requise.");
        }

        $validated = $request->validate([
            'member_id' => 'required|exists:members,id',
            'cycle_id' => 'required|exists:cycles,id',
            'tour_ids' => 'required|array|min:1',
            'tour_ids.*' => 'exists:tours,id',
        ]);

        $cycle = Cycle::findOrFail($validated['cycle_id']);
        $assocId = $user?->effectiveAssociationId() ?? $cycle->association_id;
        if ($user?->effectiveAssociationId() !== null && (int) $cycle->association_id !== (int) $user->effectiveAssociationId()) {
            abort(403, 'Ce cycle appartient à une autre association.');
        }

        $uniqueTourIds = array_values(array_unique(array_map('intval', $validated['tour_ids'])));
        $validTourCount = DB::table('tours')
            ->where('cycle_id', $cycle->id)
            ->whereIn('id', $uniqueTourIds)
            ->count();
        if ($validTourCount !== count($uniqueTourIds)) {
            return back()->with('error', 'Un ou plusieurs tours sélectionnés n’appartiennent pas à ce cycle.');
        }

        $memberModel = members::withoutGlobalScopes()->find($validated['member_id']);
        if ($memberModel && ($blockMsg = AccountStatus::memberFinancialBlockMessage($memberModel))) {
            return back()->with('error', $blockMsg);
        }

        $memberBelongs = DB::table('members')
            ->where('id', $validated['member_id'])
            ->where('association_id', $assocId)
            ->exists();
        if (! $memberBelongs) {
            return back()->with('error', 'Ce membre n’appartient pas à cette association.');
        }

        $cotisations = Cotisation::withoutGlobalScopes()
            ->whereIn('tour_id', $uniqueTourIds)
            ->where('membre_id', $validated['member_id'])
            ->whereNotIn('statut', ['payee', 'paye', 'couverte_par_caution'])
            ->orderBy('tour_id')
            ->get();

        if ($cotisations->isEmpty()) {
            return back()->with('error', 'Aucune cotisation impayée sélectionnée.');
        }

        $service = new CautionService;
        $total = 0;
        $messages = [];
        foreach ($cotisations as $cotisation) {
            $result = $service->utiliserPourCotisation($cotisation, Auth::id(), $request->input('motif'), $request->ip());
            if ($result['ok']) {
                $total += (float) ($result['montant_utilise'] ?? 0);
                $messages[] = $result['message'];
            } else {
                // stop when no more caution / cannot apply
                if ($total <= 0) {
                    return back()->with('error', $result['message']);
                }
                break;
            }
        }

        return back()->with('success', 'Paiement par caution effectué (total prélevé : '.number_format($total, 0, ',', ' ').').');
    }

    /**
     * Paiement Anticipé (1 tour, plusieurs tours, ou tout le cycle)
     */
    public function payerAnticipe(Request $request)
    {
        $user = Auth::user();
        if (! $this->canRecordManualPayment($user)) {
            abort(403, "Action non autorisée : permission 'enregistrer_paiement_manuel' requise.");
        }

        $validated = $request->validate([
            'member_id' => 'required|exists:members,id',
            'cycle_id' => 'required|exists:cycles,id',
            'mode_anticipation' => 'required|in:un_tour,plusieurs_tours,tout_cycle',
            'tour_ids' => 'nullable|array',
            'tour_ids.*' => 'exists:tours,id',
            'mode' => 'nullable|string',
            'moyen_paiement_id' => 'nullable|exists:moyens_paiement,id',
            'reference' => 'nullable|string',
        ]);

        $cycle = Cycle::findOrFail($validated['cycle_id']);
        $assocId = $user?->effectiveAssociationId() ?? $cycle->association_id;
        if ($user?->effectiveAssociationId() !== null && (int) $cycle->association_id !== (int) $user->effectiveAssociationId()) {
            abort(403, 'Ce cycle appartient à une autre association.');
        }

        $memberModel = members::withoutGlobalScopes()->find($validated['member_id']);
        if ($memberModel && ($blockMsg = AccountStatus::memberFinancialBlockMessage($memberModel))) {
            return back()->with('error', $blockMsg);
        }

        $memberBelongs = DB::table('members')
            ->where('id', $validated['member_id'])
            ->where('association_id', $assocId)
            ->exists();
        if (! $memberBelongs) {
            return redirect()->back()->with('error', 'Ce membre n’appartient pas à cette association.');
        }

        if (! empty($validated['tour_ids'])) {
            $uniqueTourIds = array_values(array_unique(array_map('intval', $validated['tour_ids'])));
            $validTourCount = DB::table('tours')
                ->where('cycle_id', $cycle->id)
                ->whereIn('id', $uniqueTourIds)
                ->count();
            if ($validTourCount !== count($uniqueTourIds)) {
                return redirect()->back()->with('error', 'Un ou plusieurs tours sélectionnés n’appartiennent pas à ce cycle.');
            }
        }

        $query = Cotisation::whereHas('tour', fn ($q) => $q->where('cycle_id', $validated['cycle_id']))
            ->where('membre_id', $validated['member_id'])
            ->whereNotIn('statut', ['payee', 'paye', 'couverte_par_caution']);

        if ($validated['mode_anticipation'] === 'un_tour') {
            if (! empty($validated['tour_ids'])) {
                $query->whereIn('tour_id', array_slice($validated['tour_ids'], 0, 1));
            } else {
                $query->orderBy('tour_id', 'asc')->limit(1);
            }
        } elseif ($validated['mode_anticipation'] === 'plusieurs_tours') {
            if (empty($validated['tour_ids'])) {
                return redirect()->back()->with('error', 'Veuillez sélectionner au moins un tour à régler.');
            }
            $query->whereIn('tour_id', $validated['tour_ids']);
        }
        // si 'tout_cycle', prend toutes les cotisations restantes du cycle

        $cotisationsAPayer = $query->get();

        if ($cotisationsAPayer->isEmpty()) {
            return redirect()->back()->with('error', 'Toutes les cotisations sélectionnées sont déjà réglées.');
        }

        DB::beginTransaction();
        try {
            $totalPaye = 0;
            $typePaiement = match ($validated['mode_anticipation']) {
                'tout_cycle' => 'anticipe_total',
                'plusieurs_tours' => 'anticipe_partiel',
                default => 'normal',
            };

            $cycle = Cycle::findOrFail($validated['cycle_id']);
            $moyen = ! empty($validated['moyen_paiement_id']) ? MoyenPaiement::find($validated['moyen_paiement_id']) : null;
            $modeLabel = $moyen ? $moyen->nom_paiement : ($validated['mode'] ?? 'Espèces');
            $assocId = $user?->effectiveAssociationId() ?? $cycle->association_id;
            $deviseSymbole = $this->deviseSymbole($cycle);

            foreach ($cotisationsAPayer as $cotisation) {
                $montantDu = $cotisation->montant_attendu - $cotisation->montant_paye;
                if ($montantDu <= 0) {
                    continue;
                }

                Paiements::create([
                    'association_id' => $assocId,
                    'cotisation_id' => $cotisation->id,
                    'montant' => $montantDu,
                    'date_paiement' => now()->toDateString(),
                    'mode' => $modeLabel,
                    'moyen_paiement_id' => $moyen?->id,
                    'reference' => $validated['reference'] ?? null,
                    'type_paiement' => $typePaiement,
                    'annule' => false,
                    'enregistre_par' => Auth::id() ?? 1,
                ]);

                $cotisation->montant_paye = $cotisation->montant_attendu;
                $cotisation->statut = 'payee';
                $cotisation->save();

                $totalPaye += $montantDu;
            }

            DB::commit();

            AuditLog::create([
                'association_id' => $assocId,
                'user_id' => Auth::id(),
                'action' => 'paiement_anticipe',
                'model_type' => 'Paiements',
                'model_id' => null,
                'nouvelles_valeurs' => [
                    'membre_id' => $validated['member_id'],
                    'cycle_id' => $validated['cycle_id'],
                    'mode' => $validated['mode_anticipation'],
                    'total_paye' => $totalPaye,
                    'nb_cotisations' => $cotisationsAPayer->count(),
                ],
                'ip_address' => $request->ip(),
            ]);

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Paiement anticipé de '.number_format($totalPaye, 0, ',', ' ')." {$deviseSymbole} enregistré avec succès.",
                ]);
            }

            return redirect()->back()->with('success', 'Paiement anticipé de '.number_format($totalPaye, 0, ',', ' ')." {$deviseSymbole} enregistré avec succès.");
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'Erreur lors du paiement anticipé : '.$e->getMessage());
        }
    }
}
