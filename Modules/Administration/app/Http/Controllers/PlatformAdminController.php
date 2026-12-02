<?php

namespace Modules\Administration\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Modules\Association\Models\Association;
use Modules\Association\Models\CleAcces;
use Modules\Association\Models\Role;
use Modules\Association\Models\Permission;
use Modules\Association\Models\StatutMembre;
use Modules\Association\Models\StatutUser;
use Modules\Association\Models\Periodicite;
use Modules\Association\Models\Devise;
use Modules\Association\Models\TypePieceIdentite;
use Modules\Association\Models\MoyenPaiement;
use Modules\Association\Models\AuditLog;
use Modules\Members\Models\members as Member;
use Modules\Cycle\Models\cycle as Cycle;
use Modules\Cotisation\Models\Paiements;
use App\Models\Users;

class PlatformAdminController extends Controller
{
    private function checkSuperAdmin()
    {
        $user = auth()->user();
        if (!$user || $user->association_id !== null) {
            abort(403, 'Accès réservé au Super Administrateur de la plateforme.');
        }
    }

    /**
     * Dashboard Super Admin
     */
    public function dashboard()
    {
        $this->checkSuperAdmin();

        $stats = [
            'total_associations' => Association::count(),
            'associations_actives' => Association::where('statut', 'en_activite')->count(),
            'associations_en_attente' => Association::where('statut', 'en_attente')->count(),
            'total_membres'      => Member::withoutGlobalScopes()->count(),
            'total_utilisateurs' => Users::withoutGlobalScopes()->whereNotNull('association_id')->count(),
            'total_cycles'       => Cycle::withoutGlobalScopes()->count(),
            'cycles_actifs'      => Cycle::withoutGlobalScopes()->where('statut', 'actif')->count(),
            'cycles_termines'    => Cycle::withoutGlobalScopes()->where('statut', 'termine')->count(),
            'total_paiements'    => Paiements::withoutGlobalScopes()->count(),
            'volume_collecte'    => Paiements::withoutGlobalScopes()->where('annule', false)->sum('montant'),
        ];

        $recentAssociations = Association::withCount(['members', 'cycles', 'users'])
            ->latest()
            ->take(5)
            ->get();

        $recentLogs = AuditLog::with(['user', 'association'])
            ->latest()
            ->take(8)
            ->get();

        return Inertia::render('SuperAdmin/Dashboard', [
            'stats'              => $stats,
            'recentAssociations' => $recentAssociations,
            'recentLogs'         => $recentLogs,
        ]);
    }

    /**
     * Liste des associations
     */
    public function associations(Request $request)
    {
        $this->checkSuperAdmin();

        $query = Association::withCount(['members', 'cycles', 'users']);

        if ($request->has('search') && !empty($request->search)) {
            $query->where('nom', 'like', '%' . $request->search . '%')
                  ->orWhere('adresse', 'like', '%' . $request->search . '%');
        }

        if ($request->has('statut') && !empty($request->statut)) {
            $query->where('statut', $request->statut);
        }

        $associations = $query->latest()->paginate(15);

        return Inertia::render('SuperAdmin/Associations/Index', [
            'associations' => $associations,
            'filters'      => $request->only(['search', 'statut']),
        ]);
    }

    /**
     * Changer le statut d'une association (approuver, suspendre, réactiver)
     */
    public function updateAssociationStatut(Request $request, Association $association)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'statut' => 'required|in:en_attente,en_activite,suspendue',
        ]);

        $ancienStatut = $association->statut;
        $association->update(['statut' => $validated['statut']]);

        AuditLog::create([
            'association_id'    => $association->id,
            'user_id'           => auth()->id(),
            'action'            => 'changement_statut_association',
            'model_type'        => 'Association',
            'model_id'          => $association->id,
            'anciennes_valeurs' => ['statut' => $ancienStatut],
            'nouvelles_valeurs' => ['statut' => $validated['statut']],
            'ip_address'        => $request->ip(),
        ]);

        return back()->with('success', 'Statut de l\'association mis à jour avec succès.');
    }

    /**
     * Clés d'accès
     */
    public function clesAcces()
    {
        $this->checkSuperAdmin();

        $cles = CleAcces::with('association')->latest()->paginate(20);

        return Inertia::render('SuperAdmin/ClesAcces/Index', [
            'cles' => $cles,
        ]);
    }

    /**
     * Générer de nouvelles clés d'accès
     */
    public function storeCleAcces(Request $request)
    {
        $this->checkSuperAdmin();

        $nombre = $request->input('nombre', 1);

        for ($i = 0; $i < $nombre; $i++) {
            $cleUnique = 'TONTINE-' . strtoupper(Str::random(4)) . '-' . strtoupper(Str::random(4)) . '-' . date('Y');
            CleAcces::create([
                'cle'    => $cleUnique,
                'statut' => 'non_utilise',
            ]);
        }

        AuditLog::create([
            'user_id'           => auth()->id(),
            'action'            => 'generation_cle_acces',
            'model_type'        => 'CleAcces',
            'nouvelles_valeurs' => ['nombre_cles' => $nombre],
            'ip_address'        => $request->ip(),
        ]);

        return back()->with('success', "{$nombre} clé(s) d'accès générée(s) avec succès.");
    }

    /**
     * Révoquer une clé d'accès
     */
    public function revokeCleAcces(CleAcces $cle)
    {
        $this->checkSuperAdmin();

        $cle->update(['statut' => 'revoque']);

        return back()->with('success', 'Clé d\'accès révoquée avec succès.');
    }

    /**
     * Liste globale des utilisateurs
     */
    public function utilisateurs(Request $request)
    {
        $this->checkSuperAdmin();

        $users = Users::withoutGlobalScopes()
            ->with(['association', 'roleModel'])
            ->whereNotNull('association_id')
            ->latest('id')
            ->paginate(20);

        return Inertia::render('SuperAdmin/Utilisateurs/Index', [
            'users' => $users,
        ]);
    }

    /**
     * Liste globale des membres
     */
    public function membres(Request $request)
    {
        $this->checkSuperAdmin();

        $members = Member::withoutGlobalScopes()
            ->with('association')
            ->latest('id')
            ->paginate(20);

        return Inertia::render('SuperAdmin/Membres/Index', [
            'members' => $members,
        ]);
    }

    /**
     * Liste globale des cycles
     */
    public function cycles(Request $request)
    {
        $this->checkSuperAdmin();

        $cycles = Cycle::withoutGlobalScopes()
            ->with(['association', 'createur'])
            ->withCount('membres')
            ->latest('id')
            ->paginate(20);

        return Inertia::render('SuperAdmin/Cycles/Index', [
            'cycles' => $cycles,
        ]);
    }

    /**
     * Liste globale des paiements
     */
    public function paiements(Request $request)
    {
        $this->checkSuperAdmin();

        $paiements = Paiements::withoutGlobalScopes()
            ->with(['cycle', 'tour', 'association'])
            ->latest('id')
            ->paginate(20);

        return Inertia::render('SuperAdmin/Paiements/Index', [
            'paiements' => $paiements,
        ]);
    }

    /**
     * Paramètres de la Plateforme (valeurs par défaut)
     */
    public function parametres()
    {
        $this->checkSuperAdmin();

        $roles = Role::whereNull('association_id')->with('permissions')->get();
        $permissions = Permission::whereNull('association_id')->get();
        $statutsMembres = StatutMembre::whereNull('association_id')->get();
        $statutsUsers = StatutUser::whereNull('association_id')->get();
        $periodicites = Periodicite::whereNull('association_id')->get();
        $devises = Devise::whereNull('association_id')->get();

        return Inertia::render('SuperAdmin/Parametres/Index', [
            'roles'          => $roles,
            'permissions'    => $permissions,
            'statutsMembres' => $statutsMembres,
            'statutsUsers'   => $statutsUsers,
            'periodicites'   => $periodicites,
            'devises'        => $devises,
        ]);
    }

    /**
     * Journal d'audit
     */
    public function auditLogs(Request $request)
    {
        $this->checkSuperAdmin();

        $logs = AuditLog::with(['user', 'association'])
            ->latest()
            ->paginate(25);

        return Inertia::render('SuperAdmin/AuditLogs/Index', [
            'logs' => $logs,
        ]);
    }

    /**
     * Gérer les Types de Pièces d'Identité au niveau Super Admin (pièces de base + pièces créées par les associations)
     */
    public function typesPieces()
    {
        $this->checkSuperAdmin();

        $pieces = TypePieceIdentite::withoutGlobalScopes()
            ->with('association')
            ->orderBy('id', 'asc')
            ->get();

        return Inertia::render('SuperAdmin/TypesPieces/Index', [
            'pieces' => $pieces,
        ]);
    }

    public function storeTypePiece(Request $request)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'code_piece'  => 'required|string|max:50',
            'nom_piece'   => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
        ]);

        TypePieceIdentite::create([
            'association_id' => null, // Pièce globale prédéfinie
            'code_piece'     => strtoupper(trim($validated['code_piece'])),
            'nom_piece'      => $validated['nom_piece'],
            'description'    => $validated['description'] ?? null,
            'statut'         => true,
        ]);

        return back()->with('success', 'Nouveau type de pièce de base enregistré.');
    }

    public function updateTypePiece(Request $request, $id)
    {
        $this->checkSuperAdmin();

        $piece = TypePieceIdentite::withoutGlobalScopes()->findOrFail($id);

        $validated = $request->validate([
            'nom_piece'   => 'sometimes|required|string|max:100',
            'description' => 'nullable|string|max:255',
            'statut'      => 'sometimes|required|boolean',
        ]);

        $piece->update($validated);

        return back()->with('success', 'Type de pièce mis à jour avec succès.');
    }

    /**
     * Gestion des Moyens de Paiement (Super Admin - Globaux pour toutes les associations)
     */
    public function moyensPaiement()
    {
        $this->checkSuperAdmin();

        $moyens = MoyenPaiement::with('association')
            ->orderBy('est_global', 'desc')
            ->orderBy('nom_paiement')
            ->get();

        return Inertia::render('SuperAdmin/MoyensPaiement/Index', [
            'moyens' => $moyens,
        ]);
    }

    public function storeMoyenPaiement(Request $request)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'code_paiement' => 'required|string|max:80|unique:moyens_paiement,code_paiement',
            'nom_paiement'  => 'required|string|max:120',
            'description'   => 'nullable|string',
            'type_paiement' => 'required|in:en_ligne,manuel',
            'statut'        => 'nullable|in:actif,inactif',
        ]);

        $moyen = MoyenPaiement::create([
            'association_id' => null,
            'code_paiement'  => strtoupper(trim($validated['code_paiement'])),
            'nom_paiement'   => $validated['nom_paiement'],
            'description'    => $validated['description'] ?? null,
            'type_paiement'  => $validated['type_paiement'],
            'est_global'     => true,
            'statut'         => $validated['statut'] ?? 'actif',
        ]);

        AuditLog::create([
            'user_id'           => auth()->id(),
            'action'            => 'creation_moyen_paiement_global',
            'model_type'        => 'MoyenPaiement',
            'model_id'          => $moyen->id,
            'nouvelles_valeurs' => $moyen->toArray(),
            'ip_address'        => $request->ip(),
        ]);

        return back()->with('success', 'Moyen de paiement global créé avec succès.');
    }

    public function updateMoyenPaiement(Request $request, MoyenPaiement $moyen)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'nom_paiement'  => 'sometimes|required|string|max:120',
            'description'   => 'nullable|string',
            'type_paiement' => 'sometimes|required|in:en_ligne,manuel',
            'statut'        => 'sometimes|required|in:actif,inactif',
        ]);

        $moyen->update($validated);

        return back()->with('success', 'Moyen de paiement mis à jour.');
    }

    public function toggleMoyenPaiement(MoyenPaiement $moyen)
    {
        $this->checkSuperAdmin();

        $nouveauStatut = $moyen->statut === 'actif' ? 'inactif' : 'actif';
        $moyen->update(['statut' => $nouveauStatut]);

        return back()->with('success', 'Statut du moyen de paiement mis à jour.');
    }
}
