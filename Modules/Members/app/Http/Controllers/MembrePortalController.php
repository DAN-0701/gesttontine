<?php

namespace Modules\Members\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Users;
use App\Services\ActiveMemberResolver;
use App\Services\IdentitySpaceService;
use App\Support\AccountStatus;
use App\Support\DateFr;
use App\Support\LoginIdentity;
use App\Support\MemberPhone;
use App\Support\PerPage;
use App\Support\PhoneNumberFormatter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Modules\Association\Models\Caution;
use Modules\Association\Models\Charte;
use Modules\Association\Models\Devise;
use Modules\Association\Models\MemberAccount;
use Modules\Association\Models\MoyenPaiement;
use Modules\Association\Models\TypePieceIdentite;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cotisation\Models\Paiements;
use Modules\Cotisation\Models\Penalites;
use Modules\Cotisation\Services\CautionService;
use Modules\Cycle\Models\cycle as Cycle;
use Modules\Cycle\Models\tours as Tour;
use Modules\Members\Models\MemberIdentityDocument;
use Modules\Members\Models\members as Member;
use Modules\Members\Services\MemberIdentityVerificationService;
use Modules\Members\Services\Ocr\OcrUnavailableException;

class MembrePortalController extends Controller
{
    private function getAuthAccount(): MemberAccount|Users|null
    {
        return LoginIdentity::fromRequest(request())?->model;
    }

    private function getAuthMember(): ?Member
    {
        $identity = LoginIdentity::fromRequest(request());
        if (! $identity) {
            return null;
        }

        $associationId = request()->hasSession()
            ? (request()->session()->get(IdentitySpaceService::SESSION_ASSOCIATION)
                ?? request()->session()->get(ActiveMemberResolver::SESSION_KEY))
            : null;

        return app(ActiveMemberResolver::class)->resolve(
            $identity,
            $associationId !== null ? (int) $associationId : null
        );
    }

    /**
     * Tableau de bord membre (avec sélecteur de cycle si le membre participe à plusieurs cycles)
     */
    public function dashboard(Request $request)
    {
        $member = $this->getAuthMember();
        if (! $member) {
            return redirect()->route('login');
        }

        // Tous les cycles auxquels le membre participe
        $allCycles = Cycle::withoutGlobalScopes()
            ->whereHas('membres', fn ($q) => $q->withoutGlobalScopes()->where('members.id', $member->id))
            ->orderBy('id', 'desc')
            ->get(['id', 'libelle', 'statut', 'periodicite', 'montant_cotisation', 'devise_code', 'devise_symbole', 'association_id']);

        $selectedCycleId = $request->input('cycle_id');
        $activeCycle = null;

        if ($selectedCycleId) {
            $activeCycle = Cycle::withoutGlobalScopes()
                ->where('id', $selectedCycleId)
                ->whereHas('membres', fn ($q) => $q->withoutGlobalScopes()->where('members.id', $member->id))
                ->with(['devise', 'tours' => fn ($q) => $q->orderBy('numero')])
                ->first();
        }

        if (! $activeCycle) {
            $activeCycle = Cycle::withoutGlobalScopes()
                ->where('statut', 'actif')
                ->whereHas('membres', fn ($q) => $q->withoutGlobalScopes()->where('members.id', $member->id))
                ->with(['devise', 'tours' => fn ($q) => $q->orderBy('numero')])
                ->latest('id')
                ->first();
        }

        if (! $activeCycle) {
            $activeCycle = Cycle::withoutGlobalScopes()
                ->whereHas('membres', fn ($q) => $q->withoutGlobalScopes()->where('members.id', $member->id))
                ->with(['devise', 'tours' => fn ($q) => $q->orderBy('numero')])
                ->latest('id')
                ->first();
        }

        $position = null;
        $monTour = null;
        $prochainTour = null;

        if ($activeCycle) {
            $pivot = DB::table('cycle_member')
                ->where('cycle_id', $activeCycle->id)
                ->where('member_id', $member->id)
                ->first();
            $position = $pivot ? $pivot->rang : null;

            // Tour dont je suis bénéficiaire
            $monTour = Tour::withoutGlobalScopes()
                ->where('cycle_id', $activeCycle->id)
                ->where('beneficiaire_id', $member->id)
                ->first();

            // Prochain tour ouvert
            $prochainTour = Tour::withoutGlobalScopes()
                ->where('cycle_id', $activeCycle->id)
                ->where('statut', 'ouvert')
                ->first();
        }

        // Charte & organigramme de l'association
        $charte = Charte::withoutGlobalScopes()
            ->where('association_id', $member->association_id)
            ->first();

        // Statistiques rapides du cycle observé (les montants sont exprimés
        // dans la devise propre au cycle).
        $deviseSymbole = $activeCycle?->devise_symbole_affiche
            ?: (Devise::defautPourAssociation($member->association_id)?->symbole ?: 'FCFA');

        $totalCotise = 0;
        $cautionTotal = 0;
        $penalitesNonPayees = 0;

        if ($activeCycle) {
            $totalCotise = Paiements::withoutGlobalScopes()
                ->whereHas('cotisation.tour', fn ($q) => $q->where('cycle_id', $activeCycle->id))
                ->whereHas('cotisation', fn ($q) => $q->where('membre_id', $member->id))
                ->where('annule', false)
                ->sum('montant');

            $cautionTotal = Caution::withoutGlobalScopes()
                ->where('member_id', $member->id)
                ->where('cycle_id', $activeCycle->id)
                ->where('statut', 'active')
                ->sum('montant_restant');

            $penalitesNonPayees = Penalites::withoutGlobalScopes()
                ->where('membre_id', $member->id)
                ->where('cycle_id', $activeCycle->id)
                ->where('statut', 'due')
                ->whereNotNull('montant')
                ->sum('montant');
        }

        return Inertia::render('Membre/Dashboard', [
            'member' => $member,
            'activeCycle' => $activeCycle,
            'availableCycles' => $allCycles,
            'selectedCycleId' => $activeCycle ? $activeCycle->id : null,
            'position' => $position,
            'monTour' => $monTour,
            'prochainTour' => $prochainTour,
            'charte' => $charte,
            'stats' => [
                'total_cotise' => $totalCotise,
                'caution_disponible' => $cautionTotal,
                'penalites_en_attente' => $penalitesNonPayees,
                'devise_symbole' => $deviseSymbole,
            ],
        ]);
    }

    /**
     * Cycles du membre (avec recherche, filtres par statut, tri, et sécurité association_id + member_id)
     */
    public function cycles(Request $request)
    {
        $member = $this->getAuthMember();
        if (! $member) {
            return redirect()->route('login');
        }

        $search = trim((string) $request->input('search', ''));
        $statut = $request->input('statut', 'tous');
        $sort = $request->input('sort', 'id_desc');

        $query = Cycle::withoutGlobalScopes()
            ->whereHas('membres', fn ($q) => $q->withoutGlobalScopes()->where('members.id', $member->id))
            ->when($member->association_id !== null, function ($q) use ($member) {
                $q->where('association_id', $member->association_id);
            })
            ->withCount('membres')
            ->with([
                'devise',
                'tours' => fn ($q) => $q->orderBy('numero')->with('beneficiaire'),
            ]);

        if ($statut && $statut !== 'tous') {
            $query->where('statut', $statut);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('libelle', 'like', "%{$search}%")
                    ->orWhere('periodicite', 'like', "%{$search}%")
                    ->orWhere('statut', 'like', "%{$search}%")
                    ->orWhereHas('tours', function ($tq) use ($search) {
                        $tq->whereHas('beneficiaire', function ($bq) use ($search) {
                            $bq->withoutGlobalScopes()
                                ->where('nom', 'like', "%{$search}%")
                                ->orWhere('prenom', 'like', "%{$search}%");
                        });
                    });
            });
        }

        match ($sort) {
            'date_debut_asc' => $query->orderBy('date_debut', 'asc'),
            'date_debut_desc' => $query->orderBy('date_debut', 'desc'),
            'date_fin_asc' => $query->orderBy('date_fin', 'asc'),
            'date_fin_desc' => $query->orderBy('date_fin', 'desc'),
            'statut' => $query->orderBy('statut', 'asc')->orderBy('id', 'desc'),
            default => $query->orderBy('id', 'desc'),
        };

        $cycles = $query->paginate(PerPage::resolve($request))
            ->withQueryString()
            ->through(function ($c) {
                $tourOuvert = $c->tours->where('statut', 'ouvert')->first()
                    ?? $c->tours->whereIn('statut', ['brouillon', 'en_attente'])->first();

                return [
                    'id' => $c->id,
                    'libelle' => $c->libelle,
                    'statut' => $c->statut,
                    'membres_count' => $c->membres_count,
                    'montant_cotisation' => (float) $c->montant_cotisation,
                    'montant_caution' => (float) ($c->montant_caution ?? 0),
                    'devise_code' => $c->devise_code ?: $c->devise?->code_devise,
                    'devise_symbole' => $c->devise_symbole
                        ?: ($c->devise?->symbole ?: ($c->devise?->code_devise ?: 'FCFA')),
                    'periodicite' => $c->periodicite,
                    'date_debut' => $c->date_debut,
                    'date_fin' => $c->date_fin,
                    'total_tours' => $c->tours->count(),
                    'prochain_tour' => $tourOuvert ? $tourOuvert->numero : null,
                    'beneficiaire_courant' => $tourOuvert && $tourOuvert->beneficiaire
                        ? ($tourOuvert->beneficiaire->prenom.' '.$tourOuvert->beneficiaire->nom)
                        : null,
                ];
            });

        return Inertia::render('Membre/Cycles/Index', [
            'member' => $member,
            'cycles' => $cycles,
            'filters' => [
                'search' => $search,
                'statut' => $statut,
                'sort' => $sort,
                'per_page' => $cycles->perPage(),
            ],
        ]);
    }

    /**
     * Détail d'un cycle pour le membre (avec tableau matriciel identique à l'admin)
     */
    public function showCycle($id)
    {
        $member = $this->getAuthMember();
        if (! $member) {
            return redirect()->route('login');
        }

        $cycle = Cycle::withoutGlobalScopes()
            ->where('id', $id)
            ->whereHas('membres', fn ($q) => $q->withoutGlobalScopes()->where('members.id', $member->id))
            ->with([
                'devise',
                'membres' => fn ($q) => $q->withoutGlobalScopes()->orderBy('cycle_member.rang'),
                'tours' => fn ($q) => $q->orderBy('numero'),
                'tours.beneficiaire',
                'tours.cotisations.membre',
                'tours.cotisations.paiements',
            ])
            ->firstOrFail();

        $membresMatrix = $cycle->membres->map(fn ($m) => [
            'id' => $m->id,
            'nom' => $m->prenom.' '.$m->nom,
            'rang' => $m->pivot->rang,
        ]);

        $toursMatrix = $cycle->tours->map(function ($tour) use ($cycle) {
            $toleranceJours = $cycle->delai_tolerance_jours ?? 0;
            $isRetardApplicable = false;
            if ($tour->date_prevue) {
                $limite = Carbon::parse($tour->date_prevue)->addDays($toleranceJours);
                $isRetardApplicable = Carbon::today()->greaterThan($limite);
            }

            return [
                'id' => $tour->id,
                'numero' => $tour->numero,
                'date_prevue' => $tour->date_prevue,
                'statut' => $tour->statut,
                'is_retard_applicable' => $isRetardApplicable,
                'beneficiaire' => $tour->beneficiaire ? [
                    'id' => $tour->beneficiaire->id,
                    'nom' => $tour->beneficiaire->prenom.' '.$tour->beneficiaire->nom,
                ] : null,
                'cotisations' => $tour->cotisations->map(function ($c) {
                    $reste = max(0, $c->montant_attendu - $c->montant_paye);

                    return [
                        'id' => $c->id,
                        'membre_id' => $c->membre_id,
                        'montant_attendu' => $c->montant_attendu,
                        'montant_paye' => $c->montant_paye,
                        'statut' => $c->statut,
                        'reste_du' => $reste,
                    ];
                }),
            ];
        });

        // Mes cotisations dans ce cycle
        $mesCotisations = Cotisation::withoutGlobalScopes()
            ->whereHas('tour', fn ($q) => $q->where('cycle_id', $cycle->id))
            ->where('membre_id', $member->id)
            ->with('tour')
            ->get();

        $assocId = $cycle->association_id ?? $member->association_id;
        // Les paiements CinetPay ne sont proposés que si la devise du cycle
        // supporte le paiement en ligne (ex. EUR non supporté par défaut).
        $deviseCycle = $cycle->devise
            ?: ($cycle->devise_id ? Devise::find($cycle->devise_id) : Devise::defautPourAssociation($assocId));
        $supporteCinetpay = (bool) ($deviseCycle?->supporte_cinetpay);
        $moyensPaiementEnLigne = $supporteCinetpay
            ? MoyenPaiement::actifsPourAssociation($assocId, 'en_ligne')
            : collect();
        $cautionCycle = Caution::withoutGlobalScopes()
            ->where('cycle_id', $cycle->id)
            ->where('member_id', $member->id)
            ->first();

        return Inertia::render('Membre/Cycles/Show', [
            'member' => $member,
            'cycle' => $cycle,
            'membresMatrix' => $membresMatrix,
            'toursMatrix' => $toursMatrix,
            'mesCotisations' => $mesCotisations,
            'moyensPaiementEnLigne' => $moyensPaiementEnLigne,
            'supporteCinetpay' => $supporteCinetpay,
            'cautionCycle' => $cautionCycle,
        ]);
    }

    /**
     * Historique des paiements
     */
    public function paiements(Request $request)
    {
        $member = $this->getAuthMember();
        if (! $member) {
            return redirect()->route('login');
        }

        $filters = $request->validate([
            'search' => 'nullable|string|max:100',
            'cycle_id' => 'nullable|integer',
            'date_debut' => 'nullable|date',
            'date_fin' => 'nullable|date',
            'montant_min' => 'nullable|numeric|min:0',
            'montant_max' => 'nullable|numeric|min:0',
            'type_paiement' => 'nullable|string|max:30',
        ]);

        $query = Paiements::withoutGlobalScopes()
            ->whereHas('cotisation', fn ($q) => $q->where('membre_id', $member->id))
            ->with(['cotisation.tour.cycle.devise', 'cotisation.membre', 'moyenPaiement']);

        if (! empty($filters['cycle_id'])) {
            $query->whereHas('cotisation.tour', fn ($q) => $q->where('cycle_id', $filters['cycle_id']));
        }

        if (! empty($filters['date_debut'])) {
            $query->whereDate('date_paiement', '>=', $filters['date_debut']);
        }

        if (! empty($filters['date_fin'])) {
            $query->whereDate('date_paiement', '<=', $filters['date_fin']);
        }

        if (isset($filters['montant_min']) && $filters['montant_min'] !== null) {
            $query->where('montant', '>=', $filters['montant_min']);
        }

        if (isset($filters['montant_max']) && $filters['montant_max'] !== null) {
            $query->where('montant', '<=', $filters['montant_max']);
        }

        if (! empty($filters['type_paiement'])) {
            if ($filters['type_paiement'] === 'normal') {
                $query->where(fn ($q) => $q->whereNull('type_paiement')->orWhere('type_paiement', 'normal'));
            } else {
                $query->where('type_paiement', $filters['type_paiement']);
            }
        }

        if (! empty($filters['search'])) {
            $term = trim($filters['search']);

            $query->where(function ($q) use ($term) {
                $like = '%'.$term.'%';

                $q->where('reference', 'like', $like)
                    ->orWhere('mode', 'like', $like)
                    ->orWhereHas('moyenPaiement', fn ($m) => $m->where('nom_paiement', 'like', $like))
                    ->orWhereHas('cotisation.tour.cycle', fn ($c) => $c->where('libelle', 'like', $like))
                    ->orWhereHas('cotisation.tour', fn ($t) => $t->where('numero', 'like', $like));

                if (is_numeric($term)) {
                    $q->orWhere('id', (int) $term)
                        ->orWhere('montant', (float) $term);
                }
            });
        }

        $paiements = $query
            ->orderBy('date_paiement', 'desc')
            ->orderByDesc('id')
            ->paginate(PerPage::resolve($request))
            ->withQueryString();

        $cycles = Cycle::withoutGlobalScopes()
            ->whereHas('membres', fn ($q) => $q->withoutGlobalScopes()->where('members.id', $member->id))
            ->orderByDesc('id')
            ->get(['id', 'libelle']);

        return Inertia::render('Membre/Paiements/Index', [
            'member' => $member,
            'paiements' => $paiements,
            'cycles' => $cycles,
            'filters' => $filters,
        ]);
    }

    /**
     * Mes cautions
     */
    public function cautions(Request $request)
    {
        $member = $this->getAuthMember();
        if (! $member) {
            return redirect()->route('login');
        }

        $cautions = Caution::withoutGlobalScopes()
            ->where('member_id', $member->id)
            ->with('cycle.devise')
            ->orderByDesc('id')
            ->paginate(PerPage::resolve($request))
            ->withQueryString();

        return Inertia::render('Membre/Cautions/Index', [
            'member' => $member,
            'cautions' => $cautions,
        ]);
    }

    /**
     * Mes pénalités
     */
    public function penalites(Request $request)
    {
        $member = $this->getAuthMember();
        if (! $member) {
            return redirect()->route('login');
        }

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'cycle_id' => $request->query('cycle_id'),
            'statut' => $request->query('statut'),
            'date_debut' => $request->query('date_debut'),
            'date_fin' => $request->query('date_fin'),
        ];

        $query = Penalites::withoutGlobalScopes()
            ->where('membre_id', $member->id)
            ->with([
                'cycle' => fn ($q) => $q->withoutGlobalScopes()->with('devise'),
                'tour' => fn ($q) => $q->withoutGlobalScopes(),
                'cotisation' => fn ($q) => $q->withoutGlobalScopes()->with([
                    'tour' => fn ($tq) => $tq->withoutGlobalScopes()->with([
                        'cycle' => fn ($cq) => $cq->withoutGlobalScopes()->with('devise'),
                    ]),
                ]),
                'reglePenalite' => fn ($q) => $q->withoutGlobalScopes()->with(['actionParametre', 'conditionParametre']),
            ]);

        if (! empty($filters['cycle_id'])) {
            $cycleFilterId = (int) $filters['cycle_id'];
            $query->where(function ($q) use ($cycleFilterId) {
                $q->where('cycle_id', $cycleFilterId)
                    ->orWhereHas('cotisation.tour', fn ($tq) => $tq->withoutGlobalScopes()->where('cycle_id', $cycleFilterId));
            });
        }

        if (! empty($filters['statut'])) {
            $query->where('statut', $filters['statut']);
        }

        if (! empty($filters['date_debut'])) {
            $query->whereDate('date_application', '>=', $filters['date_debut']);
        }

        if (! empty($filters['date_fin'])) {
            $query->whereDate('date_application', '<=', $filters['date_fin']);
        }

        if (! empty($filters['search'])) {
            $term = $filters['search'];
            $like = '%'.$term.'%';
            $query->where(function ($q) use ($like, $term) {
                $q->where('statut', 'like', $like)
                    ->orWhere('commentaire_application', 'like', $like)
                    ->orWhere('motif_annulation', 'like', $like)
                    ->orWhereHas('cycle', fn ($c) => $c->where('libelle', 'like', $like))
                    ->orWhereHas('tour', fn ($t) => $t->where('numero', 'like', $like))
                    ->orWhereHas('reglePenalite', fn ($r) => $r->where('nom', 'like', $like));
                if (is_numeric($term)) {
                    $q->orWhere('montant', (float) $term)->orWhere('id', (int) $term);
                }
            });
        }

        $penalites = $query
            ->orderByDesc('date_application')
            ->orderByDesc('id')
            ->paginate(PerPage::resolve($request))
            ->withQueryString()
            ->through(function (Penalites $p) {
                if (! $p->relationLoaded('cycle') || ! $p->cycle) {
                    $p->setRelation('cycle', $p->cotisation?->tour?->cycle);
                }
                if (! $p->relationLoaded('tour') || ! $p->tour) {
                    $p->setRelation('tour', $p->cotisation?->tour);
                }

                return $p;
            });

        $cycles = Cycle::withoutGlobalScopes()
            ->whereHas('membres', fn ($q) => $q->withoutGlobalScopes()->where('members.id', $member->id))
            ->orderByDesc('id')
            ->get(['id', 'libelle']);

        $statuts = Penalites::withoutGlobalScopes()
            ->where('membre_id', $member->id)
            ->whereNotNull('statut')
            ->select('statut')
            ->distinct()
            ->orderBy('statut')
            ->pluck('statut')
            ->values();

        return Inertia::render('Membre/Penalites/Index', [
            'member' => $member,
            'penalites' => $penalites,
            'cycles' => $cycles,
            'statuts' => $statuts,
            'filters' => $filters,
        ]);
    }

    /**
     * Effectuer un paiement (Normal ou Anticipé : 1 tour, plusieurs tours, tout le cycle)
     */
    /**
     * Le membre utilise sa propre caution pour régler ses cotisations (si caution disponible).
     */
    public function utiliserCaution(Request $request, Cotisation $cotisation)
    {
        $member = $this->getAuthMember();
        if (! $member) {
            return redirect()->route('login');
        }

        if ((int) $cotisation->membre_id !== (int) $member->id) {
            abort(403, 'Cette cotisation ne vous appartient pas.');
        }

        $result = (new CautionService)->utiliserPourCotisation(
            $cotisation,
            null,
            $request->input('motif', 'Paiement par caution initié par le membre'),
            $request->ip()
        );

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', $result['message']);
    }

    /**
     * Le membre paie un ou plusieurs tours via sa caution.
     */
    public function payerParCaution(Request $request)
    {
        $member = $this->getAuthMember();
        if (! $member) {
            return redirect()->route('login');
        }

        if ($blockMsg = AccountStatus::memberFinancialBlockMessage($member)) {
            return back()->with('error', $blockMsg);
        }

        $validated = $request->validate([
            'cycle_id' => 'required|exists:cycles,id',
            'tour_ids' => 'required|array|min:1',
            'tour_ids.*' => 'exists:tours,id',
        ]);

        $cycle = Cycle::withoutGlobalScopes()
            ->where('id', $validated['cycle_id'])
            ->where('association_id', $member->association_id)
            ->firstOrFail();

        $uniqueTourIds = array_values(array_unique(array_map('intval', $validated['tour_ids'])));
        $validTourCount = DB::table('tours')
            ->where('cycle_id', $cycle->id)
            ->whereIn('id', $uniqueTourIds)
            ->count();
        if ($validTourCount !== count($uniqueTourIds)) {
            return back()->with('error', 'Un ou plusieurs tours sélectionnés n’appartiennent pas à ce cycle.');
        }

        $cotisations = Cotisation::withoutGlobalScopes()
            ->whereIn('tour_id', $uniqueTourIds)
            ->where('membre_id', $member->id)
            ->whereNotIn('statut', ['payee', 'paye', 'couverte_par_caution'])
            ->orderBy('tour_id')
            ->get();

        if ($cotisations->isEmpty()) {
            return back()->with('error', 'Aucune cotisation impayée sélectionnée.');
        }

        $service = new CautionService;
        $total = 0;
        foreach ($cotisations as $cotisation) {
            $result = $service->utiliserPourCotisation(
                $cotisation,
                null,
                $request->input('motif', 'Paiement par caution initié par le membre'),
                $request->ip()
            );
            if ($result['ok']) {
                $total += (float) ($result['montant_utilise'] ?? 0);
            } else {
                if ($total <= 0) {
                    return back()->with('error', $result['message']);
                }
                break;
            }
        }

        return back()->with('success', 'Paiement par caution effectué (total prélevé : '.number_format($total, 0, ',', ' ').').');
    }

    public function payer(Request $request)
    {
        abort(403, 'Le paiement direct sans confirmation est désactivé. Utilisez le paiement en ligne sécurisé ou le paiement par caution.');
    }

    /**
     * Ancien endpoint conservé à des fins de référence uniquement (neutralisé).
     */
    private function payerLegacyDisabled(Request $request)
    {
        $member = $this->getAuthMember();
        if (! $member) {
            return response()->json(['message' => 'Non authentifié'], 401);
        }

        $validated = $request->validate([
            'cycle_id' => 'required|exists:cycles,id',
            'mode_paiement' => 'required|in:un_tour,plusieurs_tours,tout_cycle',
            'tour_ids' => 'nullable|array',
            'tour_ids.*' => 'exists:tours,id',
            'moyen_reglement' => 'nullable|string',
        ]);

        $cycle = Cycle::withoutGlobalScopes()->with('devise')->findOrFail($validated['cycle_id']);
        if ((int) $cycle->association_id !== (int) $member->association_id) {
            return response()->json(['message' => 'Ce cycle n\'appartient pas à votre association.'], 403);
        }
        $montantParTour = (float) $cycle->montant_cotisation;
        $deviseSymbole = $cycle->devise_symbole_affiche;

        // Récupérer les cotisations non réglées du membre pour ce cycle
        $query = Cotisation::withoutGlobalScopes()
            ->whereHas('tour', fn ($q) => $q->where('cycle_id', $cycle->id))
            ->where('membre_id', $member->id)
            ->where('statut', '!=', 'payee');

        if ($validated['mode_paiement'] === 'un_tour') {
            if (! empty($validated['tour_ids'])) {
                $query->whereIn('tour_id', array_slice($validated['tour_ids'], 0, 1));
            } else {
                $query->orderBy('tour_id', 'asc')->limit(1);
            }
        } elseif ($validated['mode_paiement'] === 'plusieurs_tours') {
            if (empty($validated['tour_ids'])) {
                return response()->json(['message' => 'Veuillez sélectionner au moins un tour.'], 422);
            }
            $query->whereIn('tour_id', $validated['tour_ids']);
        }
        // Si tout_cycle, on prend toutes les cotisations non payées du cycle

        $cotisationsAPayer = $query->get();

        if ($cotisationsAPayer->isEmpty()) {
            return response()->json(['message' => 'Toutes les cotisations sélectionnées sont déjà réglées.'], 400);
        }

        DB::beginTransaction();
        try {
            $totalPaye = 0;
            $typePaiement = match ($validated['mode_paiement']) {
                'tout_cycle' => 'anticipe_total',
                'plusieurs_tours' => 'anticipe_partiel',
                default => 'normal',
            };

            foreach ($cotisationsAPayer as $cotisation) {
                // Créer le paiement
                Paiements::create([
                    'association_id' => $member->association_id,
                    'cotisation_id' => $cotisation->id,
                    'montant' => $montantParTour,
                    'date_paiement' => now()->toDateString(),
                    'mode' => $validated['moyen_reglement'] ?? 'En ligne',
                    'type_paiement' => $typePaiement,
                    'annule' => false,
                    'enregistre_par' => Auth::guard('web')->id(),
                ]);

                // Marquer la cotisation comme payée
                $cotisation->update([
                    'montant_paye' => $montantParTour,
                    'statut' => 'payee',
                ]);

                $totalPaye += $montantParTour;
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Paiement de '.number_format($totalPaye, 0, ',', ' ')." {$deviseSymbole} effectué avec succès !",
                'total' => $totalPaye,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['message' => 'Erreur lors du traitement du paiement : '.$e->getMessage()], 500);
        }
    }

    /**
     * Page de profil du membre connecté (même modèle que le profil des comptes plateforme).
     */
    public function profil(Request $request)
    {
        $account = $this->getAuthAccount();
        $member = $this->getAuthMember();

        if (! $account || ! $member) {
            return redirect()->route('login');
        }

        $member->loadMissing('association');

        $identityDocuments = MemberIdentityDocument::withoutGlobalScopes()
            ->where('member_id', $member->id)
            ->where('association_id', $member->association_id)
            ->latest('id')
            ->get(['id', 'code_piece_declare', 'numero_piece', 'verification_status', 'ocr_result', 'verified_at', 'recto_path', 'verso_path', 'created_at'])
            ->map(fn ($doc) => [
                'id' => $doc->id,
                'code_piece_declare' => $doc->code_piece_declare,
                'numero_piece' => $doc->numero_piece,
                'verification_status' => $doc->verification_status,
                'verified_at' => $doc->verified_at?->toIso8601String(),
                'has_recto' => ! empty($doc->recto_path),
                'has_verso' => ! empty($doc->verso_path),
                'recto_url' => ! empty($doc->recto_path) ? route('membre.profil.documents.download', [$doc->id, 'recto']) : null,
                'verso_url' => ! empty($doc->verso_path) ? route('membre.profil.documents.download', [$doc->id, 'verso']) : null,
            ]);

        $typesPieces = TypePieceIdentite::withoutGlobalScopes()
            ->where(function ($q) use ($member) {
                $q->where('association_id', $member->association_id)->orWhereNull('association_id');
            })
            ->where('statut', true)
            ->orderByRaw('association_id IS NULL')
            ->orderBy('id')
            ->get(['id', 'code_piece', 'nom_piece'])
            ->unique('code_piece')
            ->values();

        return Inertia::render('Profil/Index', [
            'profil' => [
                'id' => $member->id,
                'name' => trim($member->prenom.' '.$member->nom),
                'nom' => $member->nom,
                'prenom' => $member->prenom,
                'email' => $member->email ?: ($account instanceof Users ? $account->email : $account->login),
                'telephone' => $member->telephone,
                'pays_residence' => $member->pays_residence,
                'adresse' => $member->adresse,
                'role' => 'Membre',
                'association_nom' => $member->association?->nom ?: 'Espace Membre',
                'statut' => $member->statut_nom ?: ucfirst($member->statut ?: 'actif'),
                'type_piece_identite' => $member->type_piece_identite,
                'numero_piece_identite' => $member->numero_piece_identite,
                'verification_documentaire_statut' => $member->verification_documentaire_statut,
                'created_at' => DateFr::date($account->created_at),
                'membre_depuis' => DateFr::date($member->date_adhesion),
                'last_login_at' => null,
                'is_super_admin' => false,
                'mfa_enabled' => $account->requiresMfa(),
                'mfa_mandatory' => false,
            ],
            'initialSection' => $request->query('section', 'infos'),
            'memberMode' => true,
            'identityDocuments' => $identityDocuments,
            'typesPieces' => $typesPieces,
            'updateUrl' => route('membre.profil.update', [], false),
            'passwordUrl' => route('membre.profil.password', [], false),
            'mfaUrl' => route('membre.profil.mfa', [], false),
        ]);
    }

    /**
     * Mise à jour du profil membre (avec ancien mot de passe obligatoire si mot de passe modifié)
     */
    public function updateProfil(Request $request)
    {
        $account = $this->getAuthAccount();
        $member = $this->getAuthMember();

        if (! $account || ! $member) {
            return back()->withErrors(['error' => 'Non authentifié.']);
        }

        if ($request->exists('pays_residence')) {
            $request->merge([
                'pays_residence' => PhoneNumberFormatter::normalizeCountry($request->input('pays_residence')),
            ]);
        }

        $telephoneInchange = MemberPhone::sameAsStored($request->input('telephone'), $member->telephone);

        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'prenom' => 'required|string|max:255',
            'telephone' => $telephoneInchange
                ? ['required', 'string', 'max:30']
                : array_merge(MemberPhone::validationRule('pays_residence', true), [
                    'unique:members,telephone,'.$member->id,
                ]),
            'pays_residence' => 'nullable|string|size:2',
            'adresse' => 'nullable|string|max:255',
            'old_password' => 'nullable|string',
            'new_password' => 'nullable|string|min:8',
        ], [
            'pays_residence.size' => 'Le code pays de résidence est invalide.',
        ]);

        $telephone = $telephoneInchange
            ? $member->telephone
            : MemberPhone::normalize($validated['telephone'], $validated['pays_residence'] ?? null);

        // Mise à jour des informations de base
        $member->update([
            'nom' => $validated['nom'],
            'prenom' => $validated['prenom'],
            'telephone' => $telephone,
            'pays_residence' => array_key_exists('pays_residence', $validated)
                ? ($validated['pays_residence'] ?? null)
                : $member->pays_residence,
            'adresse' => $validated['adresse'] ?? $member->adresse,
        ]);

        // Si modification du mot de passe
        if (! empty($validated['new_password'])) {
            if (empty($validated['old_password']) || ! Hash::check($validated['old_password'], $account->password)) {
                return back()->withErrors(['old_password' => 'L\'ancien mot de passe est incorrect.']);
            }

            $account->update([
                'password' => Hash::make($validated['new_password']),
                'force_password_change' => false,
                'temporary_password_expires_at' => null,
                'mfa_code_hash' => null,
                'mfa_expires_at' => null,
            ]);
        }

        return back()->with('success', 'Vos informations ont été mises à jour avec succès.');
    }

    /**
     * Changement du mot de passe du membre connecté (ancien mot de passe requis).
     */
    public function updatePassword(Request $request)
    {
        $account = $this->getAuthAccount();

        if (! $account) {
            return back()->withErrors(['error' => 'Non authentifié.']);
        }

        $data = $request->validate([
            'old_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ], [
            'old_password.required' => 'L\'ancien mot de passe est obligatoire.',
            'password.required' => 'Le nouveau mot de passe est obligatoire.',
            'password.min' => 'Le nouveau mot de passe doit contenir au moins 8 caractères.',
            'password.confirmed' => 'La confirmation du nouveau mot de passe ne correspond pas.',
        ]);

        if (! Hash::check($data['old_password'], $account->password)) {
            return back()->withErrors([
                'old_password' => 'L\'ancien mot de passe saisi est incorrect.',
            ]);
        }

        $account->update([
            'password' => Hash::make($data['password']),
            'force_password_change' => false,
            'temporary_password_expires_at' => null,
            'mfa_code_hash' => null,
            'mfa_expires_at' => null,
        ]);

        return back()->with('success', 'Votre mot de passe a été modifié avec succès.');
    }

    /**
     * Consultation / téléchargement des documents officiels de l'association
     * (charte ou organigramme) pour le membre connecté.
     */
    public function document(Request $request, string $type)
    {
        $member = $this->getAuthMember();

        if (! $member) {
            abort(403, 'Non authentifié.');
        }

        if (! in_array($type, ['charte', 'organigramme'], true)) {
            abort(404);
        }

        $charte = Charte::withoutGlobalScopes()
            ->where('association_id', $member->association_id)
            ->first();

        $path = $type === 'organigramme'
            ? $charte?->doc_organigramme
            : $charte?->doc_charte;

        if (! $path || ! Storage::disk('public')->exists($path)) {
            abort(404, 'Document indisponible.');
        }

        $absolutePath = Storage::disk('public')->path($path);
        $fileName = $type.'.'.pathinfo($path, PATHINFO_EXTENSION);

        if ($request->boolean('download')) {
            return response()->download($absolutePath, $fileName);
        }

        return response()->file($absolutePath, [
            'Content-Disposition' => 'inline; filename="'.$fileName.'"',
        ]);
    }

    /**
     * Dépôt ou remplacement d'une pièce d'identité par le membre pour son
     * association active uniquement (avec vérification OCR).
     */
    public function uploadIdentityDocument(
        Request $request,
        MemberIdentityVerificationService $verification
    ) {
        $member = $this->getAuthMember();
        if (! $member) {
            abort(403, 'Fiche membre active introuvable.');
        }

        $maxKb = (int) config('ocr.max_file_size_kb', 5120);
        $allowedExt = implode(',', (array) config('ocr.allowed_extensions', ['jpg', 'jpeg', 'png', 'pdf']));

        $data = $request->validate([
            'type_piece_identite' => 'required|string|max:60',
            'numero_piece_identite' => 'required|string|max:120',
            'recto' => ['required', 'file', "mimes:{$allowedExt}", "max:{$maxKb}"],
            'verso' => ['nullable', 'file', "mimes:{$allowedExt}", "max:{$maxKb}"],
        ]);

        if ($verification->requiresVerso($data['type_piece_identite']) && ! $request->hasFile('verso')) {
            return back()->withErrors(['verso' => 'Le verso du document est obligatoire pour ce type de pièce.']);
        }

        $typePieceModel = TypePieceIdentite::withoutGlobalScopes()
            ->where(function ($q) use ($member) {
                $q->where('association_id', $member->association_id)->orWhereNull('association_id');
            })
            ->where('code_piece', $data['type_piece_identite'])
            ->first();

        $tmpRecto = $verification->storeTemporary($request->file('recto'), (int) $member->association_id);
        $tmpVerso = $request->hasFile('verso')
            ? $verification->storeTemporary($request->file('verso'), (int) $member->association_id)
            : null;

        try {
            $ocrResult = $verification->verify($tmpRecto, $tmpVerso, [
                'nom' => (string) $member->nom,
                'prenom' => (string) $member->prenom,
                'numero_piece' => $data['numero_piece_identite'],
                'code_piece' => $data['type_piece_identite'],
                'nom_piece' => $typePieceModel?->nom_piece,
            ]);
        } catch (OcrUnavailableException $e) {
            $verification->cleanup([$tmpRecto, $tmpVerso]);

            return back()->withErrors(['recto' => $e->getMessage()]);
        }

        if ($ocrResult['status'] !== MemberIdentityVerificationService::STATUS_CONFIRMEE) {
            $verification->cleanup([$tmpRecto, $tmpVerso]);

            $member->update(['verification_documentaire_statut' => $ocrResult['status']]);
            MemberIdentityDocument::create([
                'member_id' => $member->id,
                'association_id' => $member->association_id,
                'type_piece_identite_id' => $typePieceModel?->id,
                'code_piece_declare' => $data['type_piece_identite'],
                'numero_piece' => $data['numero_piece_identite'],
                'verification_status' => $ocrResult['status'],
                'ocr_result' => $ocrResult['summary'],
                'verified_at' => now(),
            ]);

            return back()->withErrors(
                ! empty($ocrResult['mismatches']) ? $ocrResult['mismatches'] : ['recto' => $ocrResult['message']]
            );
        }

        $rectoPath = $verification->promoteToPermanent($tmpRecto, (int) $member->association_id, (int) $member->id, 'recto');
        $versoPath = $tmpVerso
            ? $verification->promoteToPermanent($tmpVerso, (int) $member->association_id, (int) $member->id, 'verso')
            : null;

        $member->update([
            'type_piece_identite' => $data['type_piece_identite'],
            'numero_piece_identite' => $data['numero_piece_identite'],
            'verification_documentaire_statut' => MemberIdentityVerificationService::STATUS_CONFIRMEE,
        ]);

        MemberIdentityDocument::create([
            'member_id' => $member->id,
            'association_id' => $member->association_id,
            'type_piece_identite_id' => $typePieceModel?->id,
            'code_piece_declare' => $data['type_piece_identite'],
            'numero_piece' => $data['numero_piece_identite'],
            'recto_path' => $rectoPath,
            'verso_path' => $versoPath,
            'verification_status' => MemberIdentityVerificationService::STATUS_CONFIRMEE,
            'ocr_result' => $ocrResult['summary'],
            'verified_at' => now(),
        ]);

        return back()->with('success', 'Correspondance documentaire confirmée.');
    }

    /**
     * Téléchargement sécurisé par le membre de son propre document (association active uniquement).
     */
    public function downloadIdentityDocument(
        Request $request,
        MemberIdentityDocument $document,
        string $side
    ) {
        $member = $this->getAuthMember();
        if (! $member || (int) $document->member_id !== (int) $member->id || (int) $document->association_id !== (int) $member->association_id) {
            abort(403, 'Accès non autorisé à ce document.');
        }

        $path = $side === 'verso' ? $document->verso_path : $document->recto_path;
        $disk = Storage::disk((string) config('ocr.disk', 'local'));
        if (! $path || ! $disk->exists($path)) {
            abort(404, 'Document introuvable.');
        }

        return $disk->response($path);
    }
}
