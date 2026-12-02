<?php

namespace Modules\Members\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Modules\Members\Models\members as Member;
use Modules\Cycle\Models\cycle as Cycle;
use Modules\Cycle\Models\tours as Tour;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cotisation\Models\Paiements;
use Modules\Cotisation\Models\Penalites;
use Modules\Association\Models\Caution;
use Modules\Association\Models\Charte;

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
     * Tableau de bord membre
     */
    public function dashboard()
    {
        $member = $this->getAuthMember();
        if (!$member) {
            return redirect()->route('login');
        }

        // Récupérer le cycle actif auquel participe le membre
        $activeCycle = Cycle::withoutGlobalScopes()
            ->where('association_id', $member->association_id)
            ->where('statut', 'actif')
            ->whereHas('membres', fn($q) => $q->where('members.id', $member->id))
            ->with(['tours' => fn($q) => $q->orderBy('date_debut_prevue')])
            ->first();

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
            ->where('statut', 'en_attente')
            ->sum('montant');

        return Inertia::render('Membre/Dashboard', [
            'member'             => $member,
            'activeCycle'        => $activeCycle,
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
     * Cycles du membre
     */
    public function cycles()
    {
        $member = $this->getAuthMember();
        if (!$member) return redirect()->route('login');

        $cycles = Cycle::withoutGlobalScopes()
            ->where('association_id', $member->association_id)
            ->whereHas('membres', fn($q) => $q->where('members.id', $member->id))
            ->withCount('membres')
            ->get();

        return Inertia::render('Membre/Cycles/Index', [
            'member' => $member,
            'cycles' => $cycles,
        ]);
    }

    /**
     * Détail d'un cycle pour le membre
     */
    public function showCycle($id)
    {
        $member = $this->getAuthMember();
        if (!$member) return redirect()->route('login');

        $cycle = Cycle::withoutGlobalScopes()
            ->where('association_id', $member->association_id)
            ->where('id', $id)
            ->with(['tours.beneficiaire', 'membres'])
            ->firstOrFail();

        // Récupérer les cotisations du cycle pour voir l'état des paiements
        $cotisations = Cotisation::withoutGlobalScopes()
            ->whereHas('tour', fn($q) => $q->where('cycle_id', $cycle->id))
            ->get();

        // Mes cotisations dans ce cycle
        $mesCotisations = Cotisation::withoutGlobalScopes()
            ->whereHas('tour', fn($q) => $q->where('cycle_id', $cycle->id))
            ->where('membre_id', $member->id)
            ->with('tour')
            ->get();

        return Inertia::render('Membre/Cycles/Show', [
            'member'         => $member,
            'cycle'          => $cycle,
            'cotisations'    => $cotisations,
            'mesCotisations' => $mesCotisations,
        ]);
    }

    /**
     * Historique des paiements
     */
    public function paiements()
    {
        $member = $this->getAuthMember();
        if (!$member) return redirect()->route('login');

        $paiements = Paiements::withoutGlobalScopes()
            ->whereHas('cotisation', fn($q) => $q->where('membre_id', $member->id))
            ->with(['cotisation.tour.cycle', 'cotisation.membre'])
            ->orderBy('date_paiement', 'desc')
            ->get();

        return Inertia::render('Membre/Paiements/Index', [
            'member'    => $member,
            'paiements' => $paiements,
        ]);
    }

    /**
     * Mes cautions
     */
    public function cautions()
    {
        $member = $this->getAuthMember();
        if (!$member) return redirect()->route('login');

        $cautions = Caution::withoutGlobalScopes()
            ->where('member_id', $member->id)
            ->with('cycle')
            ->get();

        return Inertia::render('Membre/Cautions/Index', [
            'member'   => $member,
            'cautions' => $cautions,
        ]);
    }

    /**
     * Mes pénalités
     */
    public function penalites()
    {
        $member = $this->getAuthMember();
        if (!$member) return redirect()->route('login');

        $penalites = Penalites::withoutGlobalScopes()
            ->where('membre_id', $member->id)
            ->with(['cycle', 'tour'])
            ->get();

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
}
