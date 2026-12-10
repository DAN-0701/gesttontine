<?php

namespace Modules\Members\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\PerPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Modules\Members\Models\members as Member;
use Modules\Cycle\Models\cycle as Cycle;
use Modules\Cycle\Models\tours as Tour;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cotisation\Models\Paiements;
use Modules\Cotisation\Models\Penalites;
use Modules\Association\Models\Caution;
use Modules\Association\Models\Charte;
use Modules\Association\Models\MoyenPaiement;

class MembrePortalController extends Controller
{
    private function getAuthMember(): ?Member
    {
        $account = Auth::guard('member')->user();
        if (!$account) {
            return null;
        }
        return Member::withoutGlobalScopes()->find($account->member_id);
    }

    /**
     * Tableau de bord membre (avec sélecteur de cycle si le membre participe à plusieurs cycles)
     */
    public function dashboard(Request $request)
    {
        $member = $this->getAuthMember();
        if (!$member) {
            return redirect()->route('login');
        }

        // Tous les cycles auxquels le membre participe
        $allCycles = Cycle::withoutGlobalScopes()
            ->whereHas('membres', fn($q) => $q->withoutGlobalScopes()->where('members.id', $member->id))
            ->orderBy('id', 'desc')
            ->get(['id', 'libelle', 'statut', 'periodicite', 'montant_cotisation', 'association_id']);

        $selectedCycleId = $request->input('cycle_id');
        $activeCycle = null;

        if ($selectedCycleId) {
            $activeCycle = Cycle::withoutGlobalScopes()
                ->where('id', $selectedCycleId)
                ->whereHas('membres', fn($q) => $q->withoutGlobalScopes()->where('members.id', $member->id))
                ->with(['tours' => fn($q) => $q->orderBy('numero')])
                ->first();
        }

        if (!$activeCycle) {
            $activeCycle = Cycle::withoutGlobalScopes()
                ->where('statut', 'actif')
                ->whereHas('membres', fn($q) => $q->withoutGlobalScopes()->where('members.id', $member->id))
                ->with(['tours' => fn($q) => $q->orderBy('numero')])
                ->latest('id')
                ->first();
        }

        if (!$activeCycle) {
            $activeCycle = Cycle::withoutGlobalScopes()
                ->whereHas('membres', fn($q) => $q->withoutGlobalScopes()->where('members.id', $member->id))
                ->with(['tours' => fn($q) => $q->orderBy('numero')])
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

        // Statistiques rapides
        $totalCotise = Paiements::withoutGlobalScopes()
            ->whereHas('cotisation', fn($q) => $q->where('membre_id', $member->id))
            ->where('annule', false)
            ->sum('montant');

        $cautionTotal = Caution::withoutGlobalScopes()
            ->where('member_id', $member->id)
            ->where('statut', 'active')
            ->sum('montant_restant');

        $penalitesNonPayees = Penalites::withoutGlobalScopes()
            ->where('membre_id', $member->id)
            ->where('statut', 'due')
            ->whereNotNull('montant')
            ->sum('montant');

        return Inertia::render('Membre/Dashboard', [
            'member'             => $member,
            'activeCycle'        => $activeCycle,
            'availableCycles'    => $allCycles,
            'selectedCycleId'    => $activeCycle ? $activeCycle->id : null,
            'position'           => $position,
            'monTour'            => $monTour,
            'prochainTour'       => $prochainTour,
            'charte'             => $charte,
            'stats'              => [
                'total_cotise'         => $totalCotise,
                'caution_disponible'   => $cautionTotal,
                'penalites_en_attente' => $penalitesNonPayees,
            ]
        ]);
    }

    /**
     * Cycles du membre (avec recherche, filtres par statut, tri, et sécurité association_id + member_id)
     */
    public function cycles(Request $request)
    {
        $member = $this->getAuthMember();
        if (!$member) return redirect()->route('login');

        $search = trim((string) $request->input('search', ''));
        $statut = $request->input('statut', 'tous');
        $sort   = $request->input('sort', 'id_desc');

        $query = Cycle::withoutGlobalScopes()
            ->whereHas('membres', fn($q) => $q->withoutGlobalScopes()->where('members.id', $member->id))
            ->when($member->association_id !== null, function ($q) use ($member) {
                $q->where('association_id', $member->association_id);
            })
            ->withCount('membres')
            ->with(['tours' => fn($q) => $q->orderBy('numero')->with('beneficiaire')]);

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
            'date_debut_asc'  => $query->orderBy('date_debut', 'asc'),
            'date_debut_desc' => $query->orderBy('date_debut', 'desc'),
            'date_fin_asc'    => $query->orderBy('date_fin', 'asc'),
            'date_fin_desc'   => $query->orderBy('date_fin', 'desc'),
            'statut'          => $query->orderBy('statut', 'asc')->orderBy('id', 'desc'),
            default           => $query->orderBy('id', 'desc'),
        };

        $cycles = $query->paginate(PerPage::resolve($request))
            ->withQueryString()
            ->through(function ($c) {
            $tourOuvert = $c->tours->where('statut', 'ouvert')->first()
                ?? $c->tours->whereIn('statut', ['brouillon', 'en_attente'])->first();

            return [
                'id'                   => $c->id,
                'libelle'              => $c->libelle,
                'statut'               => $c->statut,
                'membres_count'        => $c->membres_count,
                'montant_cotisation'   => (float) $c->montant_cotisation,
                'montant_caution'      => (float) ($c->montant_caution ?? 0),
                'periodicite'          => $c->periodicite,
                'date_debut'           => $c->date_debut,
                'date_fin'             => $c->date_fin,
                'total_tours'          => $c->tours->count(),
                'prochain_tour'        => $tourOuvert ? $tourOuvert->numero : null,
                'beneficiaire_courant' => $tourOuvert && $tourOuvert->beneficiaire
                    ? ($tourOuvert->beneficiaire->prenom . ' ' . $tourOuvert->beneficiaire->nom)
                    : null,
            ];
        });

        return Inertia::render('Membre/Cycles/Index', [
            'member'  => $member,
            'cycles'  => $cycles,
            'filters' => [
                'search'   => $search,
                'statut'   => $statut,
                'sort'     => $sort,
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
        if (!$member) return redirect()->route('login');

        $cycle = Cycle::withoutGlobalScopes()
            ->where('id', $id)
            ->whereHas('membres', fn($q) => $q->withoutGlobalScopes()->where('members.id', $member->id))
            ->with([
                'membres' => fn($q) => $q->withoutGlobalScopes()->orderBy('cycle_member.rang'),
                'tours'   => fn($q) => $q->orderBy('numero'),
                'tours.beneficiaire',
                'tours.cotisations.membre',
                'tours.cotisations.paiements',
            ])
            ->firstOrFail();

        $membresMatrix = $cycle->membres->map(fn($m) => [
            'id'   => $m->id,
            'nom'  => $m->prenom . ' ' . $m->nom,
            'rang' => $m->pivot->rang,
        ]);

        $toursMatrix = $cycle->tours->map(function ($tour) use ($cycle) {
            $toleranceJours = $cycle->delai_tolerance_jours ?? 0;
            $isRetardApplicable = false;
            if ($tour->date_prevue) {
                $limite = \Carbon\Carbon::parse($tour->date_prevue)->addDays($toleranceJours);
                $isRetardApplicable = \Carbon\Carbon::today()->greaterThan($limite);
            }

            return [
                'id'                   => $tour->id,
                'numero'               => $tour->numero,
                'date_prevue'          => $tour->date_prevue,
                'statut'               => $tour->statut,
                'is_retard_applicable' => $isRetardApplicable,
                'beneficiaire'         => $tour->beneficiaire ? [
                    'id'  => $tour->beneficiaire->id,
                    'nom' => $tour->beneficiaire->prenom . ' ' . $tour->beneficiaire->nom,
                ] : null,
                'cotisations'          => $tour->cotisations->map(function ($c) {
                    $reste = max(0, $c->montant_attendu - $c->montant_paye);
                    return [
                        'id'              => $c->id,
                        'membre_id'       => $c->membre_id,
                        'montant_attendu' => $c->montant_attendu,
                        'montant_paye'    => $c->montant_paye,
                        'statut'          => $c->statut,
                        'reste_du'        => $reste,
                    ];
                }),
            ];
        });

        // Mes cotisations dans ce cycle
        $mesCotisations = Cotisation::withoutGlobalScopes()
            ->whereHas('tour', fn($q) => $q->where('cycle_id', $cycle->id))
            ->where('membre_id', $member->id)
            ->with('tour')
            ->get();

        $assocId = $cycle->association_id ?? $member->association_id;
        $moyensPaiementEnLigne = MoyenPaiement::actifsPourAssociation($assocId, 'en_ligne');
        $cautionCycle = Caution::withoutGlobalScopes()
            ->where('cycle_id', $cycle->id)
            ->where('member_id', $member->id)
            ->first();

        return Inertia::render('Membre/Cycles/Show', [
            'member'                => $member,
            'cycle'                 => $cycle,
            'membresMatrix'         => $membresMatrix,
            'toursMatrix'           => $toursMatrix,
            'mesCotisations'        => $mesCotisations,
            'moyensPaiementEnLigne' => $moyensPaiementEnLigne,
            'cautionCycle'          => $cautionCycle,
        ]);
    }

    /**
     * Historique des paiements
     */
    public function paiements(Request $request)
    {
        $member = $this->getAuthMember();
        if (!$member) return redirect()->route('login');

        $paiements = Paiements::withoutGlobalScopes()
            ->whereHas('cotisation', fn($q) => $q->where('membre_id', $member->id))
            ->with(['cotisation.tour.cycle', 'cotisation.membre'])
            ->orderBy('date_paiement', 'desc')
            ->paginate(PerPage::resolve($request))
            ->withQueryString();

        return Inertia::render('Membre/Paiements/Index', [
            'member'    => $member,
            'paiements' => $paiements,
        ]);
    }

    /**
     * Mes cautions
     */
    public function cautions(Request $request)
    {
        $member = $this->getAuthMember();
        if (!$member) return redirect()->route('login');

        $cautions = Caution::withoutGlobalScopes()
            ->where('member_id', $member->id)
            ->with('cycle')
            ->orderByDesc('id')
            ->paginate(PerPage::resolve($request))
            ->withQueryString();

        return Inertia::render('Membre/Cautions/Index', [
            'member'   => $member,
            'cautions' => $cautions,
        ]);
    }

    /**
     * Mes pénalités
     */
    public function penalites(Request $request)
    {
        $member = $this->getAuthMember();
        if (!$member) return redirect()->route('login');

        $penalites = Penalites::withoutGlobalScopes()
            ->where('membre_id', $member->id)
            ->with([
                'cycle',
                'tour',
                'reglePenalite.actionParametre',
                'reglePenalite.conditionParametre',
            ])
            ->orderByDesc('date_application')
            ->orderByDesc('id')
            ->paginate(PerPage::resolve($request))
            ->withQueryString();

        return Inertia::render('Membre/Penalites/Index', [
            'member'    => $member,
            'penalites' => $penalites,
        ]);
    }

    /**
     * Effectuer un paiement (Normal ou Anticipé : 1 tour, plusieurs tours, tout le cycle)
     */
    public function payer(Request $request)
    {
        $member = $this->getAuthMember();
        if (!$member) {
            return response()->json(['message' => 'Non authentifié'], 401);
        }

        $validated = $request->validate([
            'cycle_id'      => 'required|exists:cycles,id',
            'mode_paiement' => 'required|in:un_tour,plusieurs_tours,tout_cycle',
            'tour_ids'      => 'nullable|array',
            'tour_ids.*'    => 'exists:tours,id',
            'moyen_reglement' => 'nullable|string',
        ]);

        $cycle = Cycle::withoutGlobalScopes()->findOrFail($validated['cycle_id']);
        $montantParTour = (float) $cycle->montant_cotisation;

        // Récupérer les cotisations non réglées du membre pour ce cycle
        $query = Cotisation::withoutGlobalScopes()
            ->whereHas('tour', fn($q) => $q->where('cycle_id', $cycle->id))
            ->where('membre_id', $member->id)
            ->where('statut', '!=', 'payee');

        if ($validated['mode_paiement'] === 'un_tour') {
            if (!empty($validated['tour_ids'])) {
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
                'tout_cycle'      => 'anticipe_total',
                'plusieurs_tours' => 'anticipe_partiel',
                default           => 'normal',
            };

            foreach ($cotisationsAPayer as $cotisation) {
                // Créer le paiement
                Paiements::create([
                    'association_id' => $member->association_id,
                    'cotisation_id'  => $cotisation->id,
                    'montant'        => $montantParTour,
                    'date_paiement'  => now()->toDateString(),
                    'mode'           => $validated['moyen_reglement'] ?? 'En ligne',
                    'type_paiement'  => $typePaiement,
                    'annule'         => false,
                    'enregistre_par' => Auth::id() ?? 1,
                ]);

                // Marquer la cotisation comme payée
                $cotisation->update([
                    'montant_paye' => $montantParTour,
                    'statut'       => 'payee',
                ]);

                $totalPaye += $montantParTour;
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Paiement de ' . number_format($totalPaye, 0, ',', ' ') . ' FCFA effectué avec succès !',
                'total'   => $totalPaye,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => 'Erreur lors du traitement du paiement : ' . $e->getMessage()], 500);
        }
    }

    /**
     * Mise à jour du profil membre (avec ancien mot de passe obligatoire si mot de passe modifié)
     */
    public function updateProfil(Request $request)
    {
        $account = Auth::guard('member')->user();
        $member = $this->getAuthMember();

        if (!$account || !$member) {
            return back()->withErrors(['error' => 'Non authentifié.']);
        }

        $validated = $request->validate([
            'nom'              => 'required|string|max:255',
            'prenom'           => 'required|string|max:255',
            'telephone'        => 'required|string|digits:10',
            'adresse'          => 'nullable|string|max:255',
            'old_password'     => 'nullable|string',
            'new_password'     => 'nullable|string|min:8',
        ]);

        // Mise à jour des informations de base
        $member->update([
            'nom'       => $validated['nom'],
            'prenom'    => $validated['prenom'],
            'telephone' => $validated['telephone'],
            'adresse'   => $validated['adresse'] ?? $member->adresse,
        ]);

        // Si modification du mot de passe
        if (!empty($validated['new_password'])) {
            if (empty($validated['old_password']) || !Hash::check($validated['old_password'], $account->password)) {
                return back()->withErrors(['old_password' => 'L\'ancien mot de passe est incorrect.']);
            }

            $account->update([
                'password'              => Hash::make($validated['new_password']),
                'force_password_change' => false,
            ]);
        }

        return back()->with('success', 'Vos informations ont été mises à jour avec succès.');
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
}
