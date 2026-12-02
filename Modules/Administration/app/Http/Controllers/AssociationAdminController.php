<?php

namespace Modules\Administration\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Modules\Association\Models\Role;
use Modules\Association\Models\Permission;
use Modules\Association\Models\RolePermission;
use Modules\Association\Models\UserPermission;
use Modules\Association\Models\StatutMembre;
use Modules\Association\Models\StatutUser;
use Modules\Association\Models\TypePieceIdentite;
use Modules\Association\Models\MoyenPaiement;
use Modules\Association\Models\AssociationMoyenPaiement;
use Modules\Association\Models\Periodicite;
use Modules\Association\Models\Devise;
use Modules\Association\Models\ReglePenalite;
use Modules\Association\Models\Charte;
use Modules\Association\Models\AuditLog;
use App\Models\Users;

class AssociationAdminController extends Controller
{
    private function checkAssociationAdmin()
    {
        $user = auth()->user();
        if (!$user) {
            abort(401);
        }
        if (!$user->isAssociationAdmin()) {
            abort(403, 'Accès réservé aux administrateurs de l\'association.');
        }
    }

    /**
     * Gérer les Rôles de l'association
     */
    public function roles()
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        $roles = Role::where('association_id', $assocId)
            ->with('permissions')
            ->get();

        $permissions = Permission::where(function($q) use ($assocId) {
            $q->where('association_id', $assocId)->orWhereNull('association_id');
        })->get();

        return Inertia::render('Administration/Roles/Index', [
            'roles'       => $roles,
            'permissions' => $permissions,
        ]);
    }

    public function storeRole(Request $request)
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        $validated = $request->validate([
            'nom'            => 'required|string|max:100',
            'description'    => 'nullable|string',
            'permission_ids' => 'nullable|array',
            'permission_ids.*' => 'exists:permissions,id',
        ]);

        $role = Role::create([
            'association_id' => $assocId,
            'nom'            => strtolower(trim($validated['nom'])),
            'description'    => $validated['description'] ?? null,
            'statut'         => true,
            'est_defaut'     => false,
        ]);

        if (!empty($validated['permission_ids'])) {
            foreach ($validated['permission_ids'] as $permId) {
                RolePermission::create([
                    'role_id'       => $role->id,
                    'permission_id' => $permId,
                ]);
            }
        }

        return back()->with('success', 'Rôle créé avec succès.');
    }

    public function updateRolePermissions(Request $request, Role $role)
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        if ($role->association_id !== $assocId) {
            abort(403);
        }

        $validated = $request->validate([
            'permission_ids'   => 'present|array',
            'permission_ids.*' => 'exists:permissions,id',
        ]);

        // Synchroniser
        RolePermission::where('role_id', $role->id)->delete();
        foreach ($validated['permission_ids'] as $permId) {
            RolePermission::create([
                'role_id'       => $role->id,
                'permission_id' => $permId,
            ]);
        }

        return back()->with('success', 'Permissions du rôle mises à jour.');
    }

    /**
     * Gérer les Statuts des membres
     */
    public function statutsMembres()
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        $statuts = StatutMembre::where(function($q) use ($assocId) {
            $q->where('association_id', $assocId)->orWhereNull('association_id');
        })->get();

        return Inertia::render('Administration/StatutsMembres/Index', [
            'statuts' => $statuts,
        ]);
    }

    public function storeStatutMembre(Request $request)
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        $validated = $request->validate([
            'code_statut'        => 'required|string|max:50',
            'description_statut' => 'required|string|max:255',
        ]);

        StatutMembre::create([
            'association_id'     => $assocId,
            'code_statut'        => strtolower(trim($validated['code_statut'])),
            'description_statut' => $validated['description_statut'],
            'est_defaut'         => false,
        ]);

        return back()->with('success', 'Nouveau statut membre ajouté.');
    }

    /**
     * Gérer les Statuts des utilisateurs
     */
    public function statutsUsers()
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        $statuts = StatutUser::where(function($q) use ($assocId) {
            $q->where('association_id', $assocId)->orWhereNull('association_id');
        })->get();

        return response()->json(['statuts' => $statuts]);
    }

    public function storeStatutUser(Request $request)
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        $validated = $request->validate([
            'code_statut'        => 'required|string|max:50',
            'description_statut' => 'required|string|max:255',
        ]);

        StatutUser::create([
            'association_id'     => $assocId,
            'code_statut'        => strtolower(trim($validated['code_statut'])),
            'description_statut' => $validated['description_statut'],
            'est_defaut'         => false,
        ]);

        return back()->with('success', 'Nouveau statut utilisateur ajouté.');
    }

    /**
     * Gérer les Types de Pièces d'Identité pour l'Association
     */
    public function typesPieces()
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        $pieces = TypePieceIdentite::withoutGlobalScopes()
            ->where(function ($q) use ($assocId) {
                $q->where('association_id', $assocId)->orWhereNull('association_id');
            })
            ->orderBy('id', 'asc')
            ->get();

        return Inertia::render('Administration/TypesPieces/Index', [
            'pieces' => $pieces,
        ]);
    }

    public function storeTypePiece(Request $request)
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        $validated = $request->validate([
            'code_piece'  => 'required|string|max:50',
            'nom_piece'   => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
        ]);

        TypePieceIdentite::create([
            'association_id' => $assocId,
            'code_piece'     => strtoupper(trim($validated['code_piece'])),
            'nom_piece'      => $validated['nom_piece'],
            'description'    => $validated['description'] ?? null,
            'statut'         => true,
        ]);

        return back()->with('success', 'Nouveau type de pièce d\'identité ajouté.');
    }

    public function updateTypePiece(Request $request, $id)
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        $piece = TypePieceIdentite::withoutGlobalScopes()->findOrFail($id);

        // Si la pièce appartient à l'association ou modification du statut
        if ($piece->association_id !== null && $piece->association_id !== $assocId) {
            abort(403);
        }

        $validated = $request->validate([
            'nom_piece'   => 'sometimes|required|string|max:100',
            'description' => 'nullable|string|max:255',
            'statut'      => 'sometimes|required|boolean',
        ]);

        $piece->update($validated);

        return back()->with('success', 'Type de pièce mis à jour.');
    }

    /**
     * Gérer les Périodicités
     */
    public function periodicites()
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        $periodicites = Periodicite::where(function($q) use ($assocId) {
            $q->where('association_id', $assocId)->orWhereNull('association_id');
        })->get();

        return Inertia::render('Administration/Periodicites/Index', [
            'periodicites' => $periodicites,
        ]);
    }

    public function storePeriodicite(Request $request)
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        $validated = $request->validate([
            'code_periodicite' => 'required|string|max:50',
            'description'      => 'required|string|max:255',
            'duree_jours'      => 'required|integer|min:1',
            'duree_mois'       => 'nullable|integer|min:0',
        ]);

        Periodicite::create([
            'association_id'   => $assocId,
            'code_periodicite' => strtolower(trim($validated['code_periodicite'])),
            'description'      => $validated['description'],
            'duree_jours'      => $validated['duree_jours'],
            'duree_mois'       => $validated['duree_mois'] ?? 0,
            'est_defaut'       => false,
        ]);

        return back()->with('success', 'Périodicité créée avec succès.');
    }

    /**
     * Gérer les Devises
     */
    public function devises()
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        $devises = Devise::where(function($q) use ($assocId) {
            $q->where('association_id', $assocId)->orWhereNull('association_id');
        })->get();

        return Inertia::render('Administration/Devises/Index', [
            'devises' => $devises,
        ]);
    }

    public function storeDevise(Request $request)
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        $validated = $request->validate([
            'code_devise' => 'required|string|max:10',
            'nom_devise'  => 'required|string|max:100',
        ]);

        Devise::create([
            'association_id' => $assocId,
            'code_devise'    => strtoupper(trim($validated['code_devise'])),
            'nom_devise'     => $validated['nom_devise'],
            'est_defaut'     => false,
        ]);

        return back()->with('success', 'Devise ajoutée avec succès.');
    }

    /**
     * Règles de pénalités
     */
    public function penalitesRegles()
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        $regles = ReglePenalite::where('association_id', $assocId)->get();

        return Inertia::render('Administration/PenalitesRegles/Index', [
            'regles' => $regles,
        ]);
    }

    public function storePenaliteRegle(Request $request)
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        $validated = $request->validate([
            'nom'                   => 'required|string|max:255',
            'description'           => 'nullable|string',
            'action_a_effectuer'    => 'required|string',
            'condition_application' => 'required|string',
            'valeur'                => 'nullable|numeric|min:0',
        ]);

        ReglePenalite::create([
            'association_id'        => $assocId,
            'nom'                   => $validated['nom'],
            'description'           => $validated['description'] ?? null,
            'action_a_effectuer'    => $validated['action_a_effectuer'],
            'condition_application' => $validated['condition_application'],
            'valeur'                => $validated['valeur'] ?? 0,
            'actif'                 => true,
        ]);

        return back()->with('success', 'Règle de pénalité configurée.');
    }

    /**
     * Charte et Organigramme
     */
    public function charte()
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        $charte = Charte::where('association_id', $assocId)->first();

        return Inertia::render('Administration/Charte/Index', [
            'charte' => $charte,
        ]);
    }

    public function updateCharte(Request $request)
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        $validated = $request->validate([
            'contenu'              => 'nullable|string',
            'contenu_organigramme' => 'nullable|string',
            'doc_charte'           => 'nullable|file|mimes:pdf|max:10240',
            'doc_organigramme'     => 'nullable|file|mimes:pdf|max:10240',
        ]);

        $charte = Charte::firstOrNew(['association_id' => $assocId]);

        if ($request->hasFile('doc_charte')) {
            $charte->doc_charte = $request->file('doc_charte')->store('chartes/' . $assocId, 'public');
        }
        if ($request->hasFile('doc_organigramme')) {
            $charte->doc_organigramme = $request->file('doc_organigramme')->store('organigrammes/' . $assocId, 'public');
        }

        if (isset($validated['contenu'])) {
            $charte->contenu = $validated['contenu'];
        }
        if (isset($validated['contenu_organigramme'])) {
            $charte->contenu_organigramme = $validated['contenu_organigramme'];
        }

        $charte->save();

        return back()->with('success', 'Documents et charte mis à jour avec succès.');
    }

    /**
     * Permissions individuelles par utilisateur (accorder / révoquer)
     */
    public function userPermissions(Users $user)
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        if ($user->association_id !== $assocId) {
            abort(403);
        }

        $allPermissions = Permission::where(function($q) use ($assocId) {
            $q->where('association_id', $assocId)->orWhereNull('association_id');
        })->get();

        $userPerms = UserPermission::where('user_id', $user->id)->get()->keyBy('permission_id');

        return Inertia::render('Administration/UserPermissions/Show', [
            'targetUser'     => $user->load('roleModel'),
            'allPermissions' => $allPermissions,
            'userPerms'      => $userPerms,
        ]);
    }

    public function updateUserPermission(Request $request, Users $user)
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        if ($user->association_id !== $assocId) {
            abort(403);
        }

        $validated = $request->validate([
            'permission_id' => 'required|exists:permissions,id',
            'autorise'      => 'required|boolean',
        ]);

        UserPermission::updateOrCreate(
            ['user_id' => $user->id, 'permission_id' => $validated['permission_id']],
            ['association_id' => $assocId, 'autorise' => $validated['autorise']]
        );

        return back()->with('success', 'Droit mis à jour pour l\'utilisateur.');
    }

    /**
     * Moyens de paiement de l'association (Voir globaux + gérer les siens)
     */
    private function checkPermOrAdmin(string $permission)
    {
        $user = auth()->user();
        if (!$user) {
            abort(401);
        }
        if ($user->isAssociationAdmin()) {
            return;
        }
        if (!method_exists($user, 'hasPermission') || !$user->hasPermission($permission)) {
            abort(403, "Action non autorisée : permission '{$permission}' requise.");
        }
    }

    public function moyensPaiement()
    {
        $this->checkPermOrAdmin('consulter_moyens_paiement');
        $assocId = auth()->user()->association_id;

        $overrides = AssociationMoyenPaiement::where('association_id', $assocId)
            ->pluck('statut', 'moyen_paiement_id')
            ->toArray();

        $moyens = MoyenPaiement::where(function ($q) use ($assocId) {
                $q->where('est_global', true)
                  ->orWhereNull('association_id')
                  ->orWhere('association_id', $assocId);
            })
            ->orderBy('est_global', 'desc')
            ->orderBy('nom_paiement')
            ->get()
            ->map(function ($m) use ($overrides) {
                $statutEffectif = $m->est_global
                    ? ($overrides[$m->id] ?? $m->statut)
                    : $m->statut;

                // Si désactivé globalement par le Super Admin, reste inactif pour l'association
                if ($m->est_global && $m->statut !== 'actif') {
                    $statutEffectif = 'inactif';
                }

                return [
                    'id'              => $m->id,
                    'association_id'  => $m->association_id,
                    'code_paiement'   => $m->code_paiement,
                    'nom_paiement'    => $m->nom_paiement,
                    'description'     => $m->description,
                    'type_paiement'   => $m->type_paiement,
                    'est_global'      => (bool) $m->est_global,
                    'statut_global'   => $m->statut,
                    'statut_effectif' => $statutEffectif,
                    'modifiable'      => !$m->est_global && $m->association_id !== null,
                ];
            });

        return Inertia::render('Administration/MoyensPaiement/Index', [
            'moyens' => $moyens,
        ]);
    }

    public function storeMoyenPaiement(Request $request)
    {
        $this->checkPermOrAdmin('creer_moyen_paiement');
        $assocId = auth()->user()->association_id;

        $validated = $request->validate([
            'code_paiement' => 'required|string|max:80|unique:moyens_paiement,code_paiement',
            'nom_paiement'  => 'required|string|max:120',
            'description'   => 'nullable|string',
            'type_paiement' => 'required|in:en_ligne,manuel',
        ]);

        $moyen = MoyenPaiement::create([
            'association_id' => $assocId,
            'code_paiement'  => strtoupper(trim($validated['code_paiement'])) . '_' . $assocId,
            'nom_paiement'   => $validated['nom_paiement'],
            'description'    => $validated['description'] ?? null,
            'type_paiement'  => $validated['type_paiement'],
            'est_global'     => false,
            'statut'         => 'actif',
        ]);

        AuditLog::create([
            'association_id'    => $assocId,
            'user_id'           => auth()->id(),
            'action'            => 'creation_moyen_paiement',
            'model_type'        => 'MoyenPaiement',
            'model_id'          => $moyen->id,
            'nouvelles_valeurs' => $moyen->toArray(),
            'ip_address'        => $request->ip(),
        ]);

        return back()->with('success', 'Moyen de paiement personnalisé créé avec succès.');
    }

    public function updateMoyenPaiement(Request $request, MoyenPaiement $moyen)
    {
        $this->checkPermOrAdmin('modifier_moyen_paiement');
        $assocId = auth()->user()->association_id;

        if ($moyen->est_global || $moyen->association_id === null) {
            abort(403, 'Impossible de modifier un moyen de paiement global créé par le Super Administrateur.');
        }

        if ($moyen->association_id !== $assocId) {
            abort(403);
        }

        $validated = $request->validate([
            'nom_paiement'  => 'required|string|max:120',
            'description'   => 'nullable|string',
            'type_paiement' => 'required|in:en_ligne,manuel',
        ]);

        $moyen->update($validated);

        AuditLog::create([
            'association_id'    => $assocId,
            'user_id'           => auth()->id(),
            'action'            => 'modification_moyen_paiement',
            'model_type'        => 'MoyenPaiement',
            'model_id'          => $moyen->id,
            'nouvelles_valeurs' => $validated,
            'ip_address'        => $request->ip(),
        ]);

        return back()->with('success', 'Moyen de paiement mis à jour.');
    }

    public function toggleMoyenPaiement(Request $request, MoyenPaiement $moyen)
    {
        $assocId = auth()->user()->association_id;

        if (!$moyen->est_global && $moyen->association_id !== $assocId) {
            abort(403);
        }

        if ($moyen->est_global) {
            $current = AssociationMoyenPaiement::where('association_id', $assocId)
                ->where('moyen_paiement_id', $moyen->id)
                ->value('statut') ?? $moyen->statut;

            $nouveauStatut = $current === 'actif' ? 'inactif' : 'actif';
            $this->checkPermOrAdmin($nouveauStatut === 'actif' ? 'activer_moyen_paiement' : 'desactiver_moyen_paiement');

            AssociationMoyenPaiement::updateOrCreate(
                ['association_id' => $assocId, 'moyen_paiement_id' => $moyen->id],
                ['statut' => $nouveauStatut]
            );
        } else {
            $nouveauStatut = $moyen->statut === 'actif' ? 'inactif' : 'actif';
            $this->checkPermOrAdmin($nouveauStatut === 'actif' ? 'activer_moyen_paiement' : 'desactiver_moyen_paiement');
            $moyen->update(['statut' => $nouveauStatut]);
        }

        return back()->with('success', 'Statut du moyen de paiement mis à jour.');
    }
}
