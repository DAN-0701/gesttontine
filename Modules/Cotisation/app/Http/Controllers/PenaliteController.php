<?php

namespace Modules\Cotisation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\PerPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Modules\Association\Models\Devise;
use Modules\Association\Models\ReglePenalite;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cotisation\Models\Penalites;
use Modules\Cotisation\Services\PenaliteService;
use Modules\Cycle\Models\cycle;
use Modules\Cycle\Models\Tours;
use Modules\Members\Models\members;

class PenaliteController extends Controller
{
    public function __construct(private readonly PenaliteService $penaliteService) {}

    private function checkPermission(string $permission): void
    {
        $user = Auth::user();

        if (! $user) {
            abort(401);
        }

        // hasPermission() inclut les droits de l'administrateur tout en respectant
        // les révocations verrouillées par le Super Admin.
        if (method_exists($user, 'hasPermission') && ! $user->hasPermission($permission)) {
            abort(403, "Action non autorisée : permission '{$permission}' requise.");
        }
    }

    private function associationId(): int
    {
        $associationId = Auth::user()?->effectiveAssociationId();

        if ($associationId === null) {
            abort(403, 'Cette page est réservée aux utilisateurs d\'une association.');
        }

        return (int) $associationId;
    }

    public function index(Request $request)
    {
        $this->checkPermission('penalite.consulter');
        $associationId = $this->associationId();

        $base = Penalites::withoutGlobalScopes()
            ->where('penalites.association_id', $associationId);

        $deviseDefaut = Devise::defautPourAssociation($associationId)?->symbole
            ?: (Devise::defautPourAssociation($associationId)?->code_devise ?: 'FCFA');

        // Les pénalités peuvent concerner des cycles de devises différentes :
        // on regroupe le montant dû par devise pour ne pas additionner EUR et XOF.
        $montantsEnAttente = (clone $base)
            ->where('penalites.statut', 'due')
            ->leftJoin('cycles', 'cycles.id', '=', 'penalites.cycle_id')
            ->selectRaw('cycles.devise_symbole as symbole, cycles.devise_code as code, SUM(penalites.montant) as total')
            ->groupBy('cycles.devise_symbole', 'cycles.devise_code')
            ->get()
            ->map(fn ($row) => [
                'symbole' => $row->symbole ?: ($row->code ?: $deviseDefaut),
                'total' => (float) $row->total,
            ])
            ->filter(fn ($row) => $row['total'] > 0)
            ->values()
            ->all();

        $stats = [
            'total' => (clone $base)->count(),
            'due' => (clone $base)->where('statut', 'due')->count(),
            'payee' => (clone $base)->where('statut', 'payee')->count(),
            'montant_en_attente' => (float) (clone $base)->where('statut', 'due')->sum('montant'),
            'montants_en_attente' => $montantsEnAttente,
            'devise_symbole' => $deviseDefaut,
        ];

        $query = (clone $base)
            ->with([
                'membre',
                'cycle.devise',
                'tour',
                'reglePenalite.actionParametre',
                'reglePenalite.conditionParametre',
                'appliquePar',
                'traitePar',
            ]);

        if ($request->filled('statut') && $request->input('statut') !== 'tous') {
            $query->where('statut', $request->input('statut'));
        }

        if ($search = trim((string) $request->input('search'))) {
            $query->whereHas('membre', function ($q) use ($search) {
                $q->where('nom', 'like', "%{$search}%")
                    ->orWhere('prenom', 'like', "%{$search}%");
            });
        }

        $penalites = $query
            ->orderByDesc('date_application')
            ->orderByDesc('id')
            ->paginate(PerPage::resolve($request))
            ->withQueryString();

        $membres = members::withoutGlobalScopes()
            ->where('association_id', $associationId)
            ->orderBy('nom')
            ->orderBy('prenom')
            ->get(['id', 'nom', 'prenom', 'telephone']);

        $regles = ReglePenalite::withoutGlobalScopes()
            ->where('association_id', $associationId)
            ->where('actif', true)
            ->with(['actionParametre', 'conditionParametre', 'modeParametre'])
            ->orderBy('nom')
            ->get();

        $cotisations = Cotisation::withoutGlobalScopes()
            ->where('association_id', $associationId)
            ->whereNotIn('statut', ['paye', 'payee', 'couverte_par_caution'])
            ->with(['membre', 'tour.cycle.devise'])
            ->orderByDesc('id')
            ->limit(300)
            ->get();

        $cycles = cycle::withoutGlobalScopes()
            ->where('association_id', $associationId)
            ->with(['tours' => fn ($q) => $q->select('id', 'cycle_id', 'numero', 'date_prevue', 'statut')->orderBy('numero')])
            ->orderByDesc('id')
            ->get(['id', 'libelle', 'statut']);

        $user = Auth::user();

        return Inertia::render('Penalites/Index', [
            'penalites' => $penalites,
            'stats' => $stats,
            'filters' => [
                'statut' => $request->input('statut', 'tous'),
                'search' => $request->input('search', ''),
                'per_page' => $penalites->perPage(),
            ],
            'membres' => $membres,
            'regles' => $regles,
            'cotisations' => $cotisations,
            'cycles' => $cycles,
            'peutAppliquer' => $user->hasPermission('penalite.appliquer'),
            'peutAnnuler' => $user->hasPermission('penalite.annuler'),
        ]);
    }

    public function appliquer(Request $request)
    {
        $this->checkPermission('penalite.appliquer');
        $associationId = $this->associationId();

        $validated = $request->validate([
            'membre_id' => 'required|integer|exists:members,id',
            'regle_penalite_id' => 'required|integer|exists:regles_penalites,id',
            'cycle_id' => 'nullable|integer|exists:cycles,id',
            'tour_id' => 'nullable|integer|exists:tours,id',
            'cotisation_id' => 'nullable|integer|exists:cotisations,id',
            'montant' => 'nullable|numeric|min:0',
            'date_application' => 'nullable|date',
            'date_fin' => 'nullable|date',
            'commentaire_application' => 'nullable|string|max:2000',
        ]);

        // Cohérence cycle/tour/cotisation
        $cycleId = $validated['cycle_id'] ?? null;
        $tourId = $validated['tour_id'] ?? null;
        $cotisationId = $validated['cotisation_id'] ?? null;

        if ($tourId) {
            $tour = Tours::withoutGlobalScopes()->find($tourId);
            if (! $tour || (int) $tour->association_id !== $associationId) {
                return back()->withErrors(['tour_id' => 'Tour invalide pour cette association.']);
            }
            if ($cycleId && (int) $tour->cycle_id !== (int) $cycleId) {
                return back()->withErrors(['tour_id' => 'Ce tour n\'appartient pas au cycle sélectionné.']);
            }
            $cycleId = $cycleId ?: $tour->cycle_id;
            $validated['cycle_id'] = $cycleId;
        }

        if ($cycleId) {
            $cycle = cycle::withoutGlobalScopes()->find($cycleId);
            if (! $cycle || (int) $cycle->association_id !== $associationId) {
                return back()->withErrors(['cycle_id' => 'Cycle invalide pour cette association.']);
            }
        }

        if ($cotisationId) {
            $cotisation = Cotisation::withoutGlobalScopes()->with('tour')->find($cotisationId);
            if (! $cotisation || (int) $cotisation->association_id !== $associationId) {
                return back()->withErrors(['cotisation_id' => 'Cotisation invalide pour cette association.']);
            }
            if ($tourId && (int) $cotisation->tour_id !== (int) $tourId) {
                return back()->withErrors(['cotisation_id' => 'Cette cotisation n\'appartient pas au tour sélectionné.']);
            }
            if ($cycleId && (int) ($cotisation->tour?->cycle_id) !== (int) $cycleId) {
                return back()->withErrors(['cotisation_id' => 'Cette cotisation n\'appartient pas au cycle sélectionné.']);
            }
        }

        $this->penaliteService->appliquerManuellement(
            $validated,
            $request->user(),
            $associationId
        );

        return back()->with('success', 'Pénalité ou sanction appliquée.');
    }

    /**
     * Ancien point d'entrée JSON conservé pour compatibilité.
     */
    public function store(Request $request)
    {
        $this->checkPermission('penalite.appliquer');
        $associationId = $this->associationId();

        $data = $request->validate([
            'cotisation_id' => 'required|integer|exists:cotisations,id',
            'montant' => 'required|numeric|min:0',
        ]);

        $cotisation = Cotisation::withoutGlobalScopes()->with('tour')->findOrFail($data['cotisation_id']);

        if ((int) $cotisation->association_id !== $associationId) {
            abort(403, 'Cette cotisation n\'appartient pas à votre association.');
        }

        $penalite = Penalites::withoutGlobalScopes()->create([
            'association_id' => $associationId,
            'cotisation_id' => $cotisation->id,
            'membre_id' => $cotisation->membre_id,
            'cycle_id' => $cotisation->tour?->cycle_id,
            'tour_id' => $cotisation->tour_id,
            'montant' => $data['montant'],
            'statut' => PenaliteService::STATUT_DUE,
            'date_application' => now()->toDateString(),
            'traite_par' => Auth::id(),
        ]);

        $this->penaliteService->journaliser($penalite, 'penalite_manuelle', Auth::id());

        return response()->json(['message' => 'Pénalité créée']);
    }

    public function payer(Penalites $penalite)
    {
        $this->checkPermission('penalite.appliquer');
        $this->assertOwnership($penalite);

        if ($penalite->statut === PenaliteService::STATUT_ANNULEE) {
            return back()->with('error', 'Une pénalité annulée ne peut pas être réglée.');
        }

        if ($penalite->montant === null) {
            return back()->with('error', 'Cette sanction n\'est pas financière et ne peut pas être réglée.');
        }

        $ancienStatut = $penalite->statut;

        $penalite->update([
            'statut' => PenaliteService::STATUT_PAYEE,
            'date_paiement' => now()->toDateString(),
            'traite_par' => Auth::id(),
        ]);

        $this->penaliteService->journaliser($penalite, 'penalite_payee', Auth::id(), [
            'ancien_statut' => $ancienStatut,
        ]);

        return back()->with('success', 'Pénalité réglée avec succès.');
    }

    /**
     * Annuler une pénalité avec motif d'annulation.
     */
    public function annuler(Request $request, Penalites $penalite)
    {
        $this->checkPermission('penalite.annuler');
        $this->assertOwnership($penalite);

        $data = $request->validate([
            'motif_annulation' => 'required|string|min:3|max:2000',
        ]);

        if ($penalite->statut === PenaliteService::STATUT_ANNULEE) {
            return back()->with('error', 'Cette pénalité est déjà annulée.');
        }

        $ancienStatut = $penalite->statut;

        $penalite->update([
            'statut' => PenaliteService::STATUT_ANNULEE,
            'motif_annulation' => $data['motif_annulation'],
            'traite_par' => Auth::id(),
        ]);

        $this->penaliteService->journaliser($penalite, 'penalite_annulee', Auth::id(), [
            'ancien_statut' => $ancienStatut,
            'motif_annulation' => $data['motif_annulation'],
        ]);

        return back()->with('success', 'Pénalité annulée avec succès.');
    }

    private function assertOwnership(Penalites $penalite): void
    {
        if ((int) $penalite->association_id !== $this->associationId()) {
            abort(403, 'Cette pénalité n\'appartient pas à votre association.');
        }
    }
}
