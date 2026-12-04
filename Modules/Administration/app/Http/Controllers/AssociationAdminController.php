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
use Modules\Association\Models\AssociationDevise;
use Modules\Association\Models\Periodicite;
use Modules\Association\Models\Devise;
use Modules\Association\Models\ReglePenalite;
use Modules\Association\Models\ParametrePenalite;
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
     * Autorise un administrateur d'association ou un utilisateur disposant
     * explicitement de la permission demandée.
     */
    private function checkPermissionOrAdmin(string $permission)
    {
        $user = auth()->user();
        if (!$user) {
            abort(401);
        }
        if ($user->isAssociationAdmin()) {
            return;
        }
        if (method_exists($user, 'hasPermission') && $user->hasPermission($permission)) {
            return;
        }
        abort(403, "Action non autorisée : permission '{$permission}' requise.");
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
        })->orderByDesc('association_id')->get()->unique('nom')->values();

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

    public function updateRole(Request $request, Role $role)
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        if ($role->association_id !== $assocId) {
            abort(403);
        }

        $validated = $request->validate([
            'nom'              => 'required|string|max:100',
            'description'      => 'nullable|string',
            'permission_ids'   => 'present|array',
            'permission_ids.*' => 'exists:permissions,id',
        ]);

        $role->update([
            'nom'         => strtolower(trim($validated['nom'])),
            'description' => $validated['description'] ?? null,
        ]);

        RolePermission::where('role_id', $role->id)->delete();
        foreach ($validated['permission_ids'] as $permId) {
            RolePermission::create([
                'role_id'       => $role->id,
                'permission_id' => $permId,
            ]);
        }

        return back()->with('success', 'Rôle modifié avec succès.');
    }

    public function toggleRole(Role $role)
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        if ($role->association_id !== $assocId) {
            abort(403);
        }

        $role->update(['statut' => !$role->statut]);
        $etat = $role->statut ? 'activé' : 'suspendu';

        return back()->with('success', "Le rôle « {$role->nom} » a été {$etat}.");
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

        $overrides = AssociationDevise::where('association_id', $assocId)
            ->get()
            ->keyBy('devise_id');

        $hasExplicitDefault = $overrides->contains(fn ($o) => $o->est_defaut && $o->est_actif);

        $devises = Devise::whereNull('association_id')
            ->orderBy('code_devise')
            ->get()
            ->map(function ($d) use ($overrides, $hasExplicitDefault) {
                $pivot = $overrides->get($d->id);
                $estActif = $d->statut === 'actif' && ($pivot ? (bool) $pivot->est_actif : true);
                $estDefaut = $pivot
                    ? ($pivot->est_defaut && $estActif)
                    : (!$hasExplicitDefault && $d->code_devise === 'XOF' && $estActif);

                return [
                    'id'                => $d->id,
                    'code_devise'       => $d->code_devise,
                    'nom_devise'        => $d->nom_devise,
                    'symbole'           => $d->symbole ?: $d->code_devise,
                    'supporte_cinetpay' => (bool) $d->supporte_cinetpay,
                    'statut_global'     => $d->statut,
                    'est_actif'         => $estActif,
                    'est_defaut'        => $estDefaut,
                ];
            });

        return Inertia::render('Administration/Devises/Index', [
            'devises' => $devises,
        ]);
    }

    public function storeDevise(Request $request)
    {
        abort(403, 'La création de devises est réservée au Super Administrateur.');
    }

    public function toggleDevise(Devise $devise)
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        if ($devise->association_id !== null) {
            abort(403);
        }

        if ($devise->statut !== 'actif') {
            return back()->with('error', 'Cette devise est désactivée au niveau de la plateforme.');
        }

        $pivot = AssociationDevise::where('association_id', $assocId)
            ->where('devise_id', $devise->id)
            ->first();

        $nouvelEtat = $pivot ? !$pivot->est_actif : false;

        AssociationDevise::updateOrCreate(
            ['association_id' => $assocId, 'devise_id' => $devise->id],
            [
                'est_actif'  => $nouvelEtat,
                'est_defaut' => $nouvelEtat ? ($pivot?->est_defaut ?? false) : false,
            ]
        );

        return back()->with('success', "Statut de la devise {$devise->code_devise} mis à jour pour votre association.");
    }

    public function setDefautDevise(Devise $devise)
    {
        $this->checkAssociationAdmin();
        $assocId = auth()->user()->association_id;

        if ($devise->association_id !== null || $devise->statut !== 'actif') {
            return back()->with('error', 'Cette devise n\'est pas disponible.');
        }

        AssociationDevise::where('association_id', $assocId)->update(['est_defaut' => false]);

        AssociationDevise::updateOrCreate(
            ['association_id' => $assocId, 'devise_id' => $devise->id],
            ['est_actif' => true, 'est_defaut' => true]
        );

        return back()->with('success', "{$devise->code_devise} définie comme devise par défaut.");
    }

    /**
     * Règles de pénalités
     */
    public function penalitesRegles()
    {
        $this->checkPermissionOrAdmin('regle_penalite.gerer');
        $assocId = auth()->user()->association_id;

        $regles = ReglePenalite::withoutGlobalScopes()
            ->where('association_id', $assocId)
            ->with(['actionParametre', 'conditionParametre', 'modeParametre'])
            ->orderByDesc('actif')
            ->orderBy('nom')
            ->get();

        $parametres = ParametrePenalite::visiblesPour($assocId)
            ->actif()
            ->orderBy('nom')
            ->get();

        return Inertia::render('Administration/PenalitesRegles/Index', [
            'regles' => $regles,
            'actions' => $parametres->where('categorie', 'action')->values(),
            'conditions' => $parametres->where('categorie', 'condition')->values(),
            'modes' => $parametres->where('categorie', 'mode')->values(),
        ]);
    }

    public function storePenaliteRegle(Request $request)
    {
        $this->checkPermissionOrAdmin('regle_penalite.gerer');
        $assocId = auth()->user()->association_id;

        $validated = $this->validatePenaliteRegle($request, $assocId);

        ReglePenalite::create([
            'association_id' => $assocId,
            'nom' => $validated['nom'],
            'description' => $validated['description'] ?? null,
            'action_parametre_id' => $validated['action_parametre_id'],
            'condition_parametre_id' => $validated['condition_parametre_id'],
            'mode_parametre_id' => $validated['mode_parametre_id'],
            'seuil' => $validated['seuil'] ?? null,
            'valeur' => $validated['valeur'] ?? 0,
            'actif' => $validated['actif'] ?? true,
        ]);

        return back()->with('success', 'Règle de pénalité configurée.');
    }

    public function updatePenaliteRegle(Request $request, ReglePenalite $regle)
    {
        $this->checkPermissionOrAdmin('regle_penalite.gerer');
        $assocId = auth()->user()->association_id;

        if ((int) $regle->association_id !== (int) $assocId) {
            abort(403);
        }

        $validated = $this->validatePenaliteRegle($request, $assocId);

        $regle->update([
            'nom' => $validated['nom'],
            'description' => $validated['description'] ?? null,
            'action_parametre_id' => $validated['action_parametre_id'],
            'condition_parametre_id' => $validated['condition_parametre_id'],
            'mode_parametre_id' => $validated['mode_parametre_id'],
            'seuil' => $validated['seuil'] ?? null,
            'valeur' => $validated['valeur'] ?? 0,
            'actif' => $validated['actif'] ?? $regle->actif,
        ]);

        return back()->with('success', 'Règle de pénalité mise à jour.');
    }

    public function togglePenaliteRegle(ReglePenalite $regle)
    {
        $this->checkPermissionOrAdmin('regle_penalite.gerer');
        $assocId = auth()->user()->association_id;

        if ((int) $regle->association_id !== (int) $assocId) {
            abort(403);
        }

        $regle->update(['actif' => !$regle->actif]);

        return back()->with('success', $regle->actif
            ? 'Règle activée.'
            : 'Règle désactivée.');
    }

    public function destroyPenaliteRegle(ReglePenalite $regle)
    {
        $this->checkPermissionOrAdmin('regle_penalite.gerer');
        $assocId = auth()->user()->association_id;

        if ((int) $regle->association_id !== (int) $assocId) {
            abort(403);
        }

        if ($regle->penalites()->withoutGlobalScopes()->exists()) {
            return back()->with('error', 'Cette règle est déjà utilisée par des pénalités et ne peut pas être supprimée. Désactivez-la plutôt.');
        }

        $regle->delete();

        return back()->with('success', 'Règle de pénalité supprimée.');
    }

    private function validatePenaliteRegle(Request $request, int $assocId): array
    {
        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'description' => 'nullable|string',
            'action_parametre_id' => 'required|integer|exists:parametres_penalites,id',
            'condition_parametre_id' => 'required|integer|exists:parametres_penalites,id',
            'mode_parametre_id' => 'required|integer|exists:parametres_penalites,id',
            'seuil' => 'nullable|integer|min:0',
            'valeur' => 'nullable|numeric|min:0',
            'actif' => 'sometimes|boolean',
        ]);

        $this->assertParametreCategorie($assocId, (int) $validated['action_parametre_id'], 'action', 'action_parametre_id');
        $this->assertParametreCategorie($assocId, (int) $validated['condition_parametre_id'], 'condition', 'condition_parametre_id');
        $this->assertParametreCategorie($assocId, (int) $validated['mode_parametre_id'], 'mode', 'mode_parametre_id');

        return $validated;
    }

    private function assertParametreCategorie(int $assocId, int $parametreId, string $categorie, string $field): void
    {
        $valide = ParametrePenalite::where('id', $parametreId)
            ->where('categorie', $categorie)
            ->where(function ($query) use ($assocId) {
                $query->whereNull('association_id')
                    ->orWhere('association_id', $assocId);
            })
            ->exists();

        if (!$valide) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $field => "Le paramètre sélectionné n'est pas valide pour la catégorie {$categorie}.",
            ]);
        }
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

        $moyens = MoyenPaiement::where(function ($q) {
                $q->where('est_global', true)
                  ->orWhereNull('association_id');
            })
            ->orderBy('nom_paiement')
            ->get()
            ->map(function ($m) use ($overrides) {
                $statutEffectif = $overrides[$m->id] ?? $m->statut;

                if ($m->statut !== 'actif') {
                    $statutEffectif = 'inactif';
                }

                return [
                    'id'              => $m->id,
                    'code_paiement'   => $m->code_paiement,
                    'nom_paiement'    => $m->nom_paiement,
                    'description'     => $m->description,
                    'type_paiement'   => $m->type_paiement,
                    'fournisseur'     => $m->fournisseur ?? ($m->type_paiement === 'en_ligne' ? 'cinetpay' : 'manuel'),
                    'statut_global'   => $m->statut,
                    'statut_effectif' => $statutEffectif,
                ];
            });

        return Inertia::render('Administration/MoyensPaiement/Index', [
            'moyens' => $moyens,
        ]);
    }

    public function storeMoyenPaiement(Request $request)
    {
        abort(403, 'La création de moyens de paiement est réservée au Super Administrateur.');
    }

    public function updateMoyenPaiement(Request $request, MoyenPaiement $moyen)
    {
        abort(403, 'La modification des moyens de paiement est réservée au Super Administrateur.');
    }

    public function toggleMoyenPaiement(Request $request, MoyenPaiement $moyen)
    {
        $assocId = auth()->user()->association_id;

        if (!$moyen->est_global && $moyen->association_id !== null) {
            abort(403);
        }

        if ($moyen->statut !== 'actif') {
            return back()->with('error', 'Ce moyen de paiement est désactivé par la plateforme.');
        }

        $current = AssociationMoyenPaiement::where('association_id', $assocId)
            ->where('moyen_paiement_id', $moyen->id)
            ->value('statut') ?? $moyen->statut;

        $nouveauStatut = $current === 'actif' ? 'inactif' : 'actif';
        $this->checkPermOrAdmin($nouveauStatut === 'actif' ? 'activer_moyen_paiement' : 'desactiver_moyen_paiement');

        AssociationMoyenPaiement::updateOrCreate(
            ['association_id' => $assocId, 'moyen_paiement_id' => $moyen->id],
            ['statut' => $nouveauStatut]
        );

        return back()->with('success', 'Statut du moyen de paiement mis à jour.');
    }
}
