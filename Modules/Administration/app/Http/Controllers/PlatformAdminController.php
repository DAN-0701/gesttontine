<?php

namespace Modules\Administration\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Users;
use App\Notifications\SubscriptionAccessKeyNotification;
use App\Support\AccountStatus;
use App\Support\AssistanceService;
use App\Support\PerPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification as MailNotification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Modules\Abonnement\Models\Abonnement;
use Modules\Abonnement\Models\SouscriptionAbonnement;
use Modules\Administration\Models\Notification;
use Modules\Association\Models\Association;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\AutorisationAssistance;
use Modules\Association\Models\CleAcces;
use Modules\Association\Models\DemandeAssistance;
use Modules\Association\Models\Devise;
use Modules\Association\Models\MoyenPaiement;
use Modules\Association\Models\ParametrePlateforme;
use Modules\Association\Models\Periodicite;
use Modules\Association\Models\Permission;
use Modules\Association\Models\Role;
use Modules\Association\Models\RolePermission;
use Modules\Association\Models\StatutMembre;
use Modules\Association\Models\StatutUser;
use Modules\Association\Models\TypePieceIdentite;
use Modules\Cotisation\Models\Paiements;
use Modules\Cycle\Models\cycle as Cycle;
use Modules\Members\Models\members as Member;

class PlatformAdminController extends Controller
{
    private function checkSuperAdmin()
    {
        $user = Auth::user();
        if (! $user || $user->association_id !== null) {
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
            'total_membres' => Member::withoutGlobalScopes()->count(),
            'total_utilisateurs' => Users::withoutGlobalScopes()->whereNotNull('association_id')->count(),
            'total_cycles' => Cycle::withoutGlobalScopes()->count(),
            'cycles_actifs' => Cycle::withoutGlobalScopes()->where('statut', 'actif')->count(),
            'cycles_termines' => Cycle::withoutGlobalScopes()->where('statut', 'termine')->count(),
            'total_paiements' => Paiements::withoutGlobalScopes()->count(),
            'volume_collecte' => Paiements::withoutGlobalScopes()->where('annule', false)->sum('montant'),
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
            'stats' => $stats,
            'recentAssociations' => $recentAssociations,
            'recentLogs' => $recentLogs,
        ]);
    }

    /**
     * Liste des associations
     */
    public function associations(Request $request)
    {
        $this->checkSuperAdmin();

        $query = Association::withCount(['members', 'cycles', 'users']);

        if ($request->has('search') && ! empty($request->search)) {
            $query->where('nom', 'like', '%'.$request->search.'%')
                ->orWhere('adresse', 'like', '%'.$request->search.'%');
        }

        if ($request->has('statut') && ! empty($request->statut)) {
            $query->where('statut', $request->statut);
        }

        $associations = $query->latest()->paginate(PerPage::resolve($request))->withQueryString();

        $superAdminId = Auth::id();

        $demandesEnAttente = DemandeAssistance::withoutGlobalScopes()
            ->where('super_admin_id', $superAdminId)
            ->where('statut', DemandeAssistance::STATUT_EN_ATTENTE)
            ->get()
            ->keyBy('association_id');

        $autorisationsActives = AutorisationAssistance::withoutGlobalScopes()
            ->where('super_admin_id', $superAdminId)
            ->where('statut', AutorisationAssistance::STATUT_ACTIVE)
            ->where('date_expiration', '>', now())
            ->orderByDesc('date_expiration')
            ->get()
            ->keyBy('association_id');

        $assistanceParAssociation = $associations->getCollection()
            ->mapWithKeys(function (Association $association) use ($demandesEnAttente, $autorisationsActives) {
                $autorisation = $autorisationsActives->get($association->id);
                $demande = $demandesEnAttente->get($association->id);

                return [
                    $association->id => [
                        'demande_en_attente_id' => $demande?->id,
                        'autorisation_id' => $autorisation?->id,
                        'type_assistance' => $autorisation?->type_assistance,
                        'type_libelle' => $autorisation?->libelleType(),
                        'expires_at' => $autorisation?->date_expiration?->toIso8601String(),
                    ],
                ];
            });

        return Inertia::render('SuperAdmin/Associations/Index', [
            'associations' => $associations,
            'filters' => $request->only(['search', 'statut']),
            'assistanceAssociationId' => $request->session()->get('assistance_association_id')
                ? (int) $request->session()->get('assistance_association_id')
                : null,
            'assistanceParAssociation' => $assistanceParAssociation,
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
            'association_id' => $association->id,
            'user_id' => auth()->id(),
            'action' => 'changement_statut_association',
            'model_type' => 'Association',
            'model_id' => $association->id,
            'anciennes_valeurs' => ['statut' => $ancienStatut],
            'nouvelles_valeurs' => ['statut' => $validated['statut']],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Statut de l\'association mis à jour avec succès.');
    }

    /**
     * Clés d'accès
     */
    public function clesAcces(Request $request)
    {
        $this->checkSuperAdmin();

        $cles = CleAcces::with('association')->latest()->paginate(PerPage::resolve($request))->withQueryString();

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
            $cleUnique = 'TONTINE-'.strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4)).'-'.date('Y');
            CleAcces::create([
                'cle' => $cleUnique,
                'statut' => 'non_utilise',
            ]);
        }

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'generation_cle_acces',
            'model_type' => 'CleAcces',
            'nouvelles_valeurs' => ['nombre_cles' => $nombre],
            'ip_address' => $request->ip(),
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

        $this->journaliser('revocation_cle', $cle->id, ['statut' => 'revoque'], 'CleAcces');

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
            ->paginate(PerPage::resolve($request))
            ->withQueryString();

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
            ->paginate(PerPage::resolve($request))
            ->withQueryString();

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
            ->paginate(PerPage::resolve($request))
            ->withQueryString();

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
            ->with(['cotisation.tour.cycle', 'association'])
            ->latest('id')
            ->paginate(PerPage::resolve($request))
            ->withQueryString();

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
            'roles' => $roles,
            'permissions' => $permissions,
            'statutsMembres' => $statutsMembres,
            'statutsUsers' => $statutsUsers,
            'periodicites' => $periodicites,
            'devises' => $devises,
            'assistanceDureeHeures' => ParametrePlateforme::dureeAssistanceHeures(),
        ]);
    }

    /**
     * Durée par défaut des autorisations d'assistance (en heures).
     */
    public function updateParametresAssistance(Request $request)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'duree_heures' => 'required|integer|min:1|max:720',
        ], [
            'duree_heures.required' => "La durée d'assistance est obligatoire.",
            'duree_heures.min' => 'La durée minimale est de 1 heure.',
            'duree_heures.max' => 'La durée maximale est de 720 heures (30 jours).',
        ]);

        ParametrePlateforme::definir(
            ParametrePlateforme::DUREE_ASSISTANCE_CLE,
            (int) $validated['duree_heures'],
        );

        $this->journaliser('modification_parametre_assistance', 0, [
            'duree_heures' => (int) $validated['duree_heures'],
        ], 'ParametrePlateforme');

        return back()->with('success', "Durée d'assistance mise à jour : {$validated['duree_heures']} heure(s).");
    }

    /**
     * Active / désactive un statut membre global.
     */
    public function toggleStatutMembreGlobal($statut)
    {
        $this->checkSuperAdmin();

        $modele = StatutMembre::withoutGlobalScopes()->findOrFail($statut);
        if ($modele->association_id !== null) {
            abort(403, 'Ce statut appartient à une association.');
        }

        $modele->update(['actif' => ! $modele->actif]);

        $this->journaliser(
            $modele->actif ? 'activation_statut_membre_global' : 'desactivation_statut_membre_global',
            $modele->id,
            ['code_statut' => $modele->code_statut, 'actif' => (bool) $modele->actif],
            'StatutMembre'
        );

        return back()->with('success', $modele->actif
            ? 'Statut membre global activé.'
            : 'Statut membre global désactivé.');
    }

    /**
     * Active / désactive un statut utilisateur global.
     */
    public function toggleStatutUserGlobal($statut)
    {
        $this->checkSuperAdmin();

        $modele = StatutUser::withoutGlobalScopes()->findOrFail($statut);
        if ($modele->association_id !== null) {
            abort(403, 'Ce statut appartient à une association.');
        }

        $modele->update(['actif' => ! $modele->actif]);

        $this->journaliser(
            $modele->actif ? 'activation_statut_utilisateur_global' : 'desactivation_statut_utilisateur_global',
            $modele->id,
            ['code_statut' => $modele->code_statut, 'actif' => (bool) $modele->actif],
            'StatutUser'
        );

        return back()->with('success', $modele->actif
            ? 'Statut utilisateur global activé.'
            : 'Statut utilisateur global désactivé.');
    }

    /**
     * Active / désactive une périodicité globale.
     */
    public function togglePeriodiciteGlobal($periodicite)
    {
        $this->checkSuperAdmin();

        $modele = Periodicite::withoutGlobalScopes()->findOrFail($periodicite);
        if ($modele->association_id !== null) {
            abort(403, 'Cette périodicité appartient à une association.');
        }

        $modele->update(['actif' => ! $modele->actif]);

        $this->journaliser(
            $modele->actif ? 'activation_periodicite_globale' : 'desactivation_periodicite_globale',
            $modele->id,
            ['code_periodicite' => $modele->code_periodicite, 'actif' => (bool) $modele->actif],
            'Periodicite'
        );

        return back()->with('success', $modele->actif
            ? 'Périodicité globale activée.'
            : 'Périodicité globale désactivée.');
    }

    /**
     * Rôles globaux (gérés par le Super Administrateur).
     */
    public function roles()
    {
        $this->checkSuperAdmin();

        $roles = Role::withoutGlobalScopes()
            ->whereNull('association_id')
            ->whereNull('deleted_at')
            ->with(['permissions' => fn ($q) => $q->withoutGlobalScopes()])
            ->orderBy('nom')
            ->get();

        $permissions = Permission::withoutGlobalScopes()
            ->whereNull('association_id')
            ->orderBy('nom')
            ->get();

        return Inertia::render('SuperAdmin/Roles/Index', [
            'roles' => $roles,
            'permissions' => $permissions,
        ]);
    }

    public function storeRole(Request $request)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'nom' => [
                'required', 'string', 'max:100',
                Rule::unique('roles', 'nom')->where(function ($q) {
                    $q->whereNull('association_id')->whereNull('deleted_at');
                }),
            ],
            'description' => 'nullable|string|max:255',
            'permission_ids' => 'nullable|array',
            'permission_ids.*' => 'exists:permissions,id',
        ], [
            'nom.unique' => 'Un rôle global portant ce nom existe déjà.',
        ]);

        $role = Role::create([
            'association_id' => null,
            'nom' => strtolower(trim($validated['nom'])),
            'description' => $validated['description'] ?? null,
            'statut' => true,
            'est_defaut' => false,
        ]);

        foreach ($validated['permission_ids'] ?? [] as $permissionId) {
            RolePermission::create([
                'role_id' => $role->id,
                'permission_id' => $permissionId,
            ]);
        }

        $this->journaliser('creation_role_global', $role->id, ['nom' => $role->nom], 'Role');

        return back()->with('success', 'Rôle global créé avec succès.');
    }

    public function updateRole(Request $request, Role $role)
    {
        $this->checkSuperAdmin();

        if ($role->association_id !== null) {
            abort(403, 'Ce rôle appartient à une association.');
        }

        $validated = $request->validate([
            'nom' => [
                'required', 'string', 'max:100',
                Rule::unique('roles', 'nom')->where(function ($q) {
                    $q->whereNull('association_id')->whereNull('deleted_at');
                })->ignore($role->id),
            ],
            'description' => 'nullable|string|max:255',
            'permission_ids' => 'present|array',
            'permission_ids.*' => 'exists:permissions,id',
        ], [
            'nom.unique' => 'Un rôle global portant ce nom existe déjà.',
        ]);

        $role->update([
            'nom' => strtolower(trim($validated['nom'])),
            'description' => $validated['description'] ?? null,
        ]);

        RolePermission::where('role_id', $role->id)->delete();
        foreach ($validated['permission_ids'] as $permissionId) {
            RolePermission::create([
                'role_id' => $role->id,
                'permission_id' => $permissionId,
            ]);
        }

        $this->journaliser('modification_role_global', $role->id, ['nom' => $role->nom], 'Role');

        return back()->with('success', 'Rôle global mis à jour.');
    }

    public function toggleRole(Role $role)
    {
        $this->checkSuperAdmin();

        if ($role->association_id !== null) {
            abort(403, 'Ce rôle appartient à une association.');
        }

        $role->update(['statut' => ! $role->statut]);

        $this->journaliser(
            $role->statut ? 'activation_role_global' : 'suspension_role_global',
            $role->id,
            ['nom' => $role->nom, 'statut' => (bool) $role->statut],
            'Role'
        );

        return back()->with('success', $role->statut
            ? 'Rôle global activé.'
            : 'Rôle global désactivé.');
    }

    public function destroyRole(Role $role)
    {
        $this->checkSuperAdmin();

        if ($role->association_id !== null) {
            abort(403, 'Ce rôle appartient à une association.');
        }

        $nom = $role->nom;
        $role->delete();

        $this->journaliser('suppression_role_global', $role->id, ['nom' => $nom], 'Role');

        return back()->with('success', 'Rôle global supprimé (suppression logique).');
    }

    /**
     * Gestion complète des Super Administrateurs de la plateforme.
     */
    public function superAdmins()
    {
        $this->checkSuperAdmin();

        $superAdmins = Users::withTrashed()
            ->whereNull('association_id')
            ->with(['statutModel' => fn ($q) => $q->withoutGlobalScopes()])
            ->orderByDesc('id')
            ->get()
            ->map(fn (Users $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'statut_id' => $user->statut_id,
                'statut_nom' => $user->statutModel
                    ? ($user->statutModel->description_statut ?: $user->statutModel->code_statut)
                    : 'Actif',
                'actif' => AccountStatus::isUserAllowed($user),
                'supprime' => $user->trashed(),
                'created_at' => $user->created_at,
                'last_login_at' => $user->last_login_at,
            ]);

        $statuts = StatutUser::withoutGlobalScopes()
            ->whereNull('association_id')
            ->orderBy('id')
            ->get();

        return Inertia::render('SuperAdmin/SuperAdmins/Index', [
            'superAdmins' => $superAdmins,
            'statuts' => $statuts,
        ]);
    }

    public function storeSuperAdmin(Request $request)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')->whereNull('deleted_at'),
            ],
            'password' => 'required|string|min:8',
        ], [
            'email.unique' => 'Cette adresse email est déjà utilisée.',
        ]);

        $statutActif = $this->statutGlobalParCode('actif');

        $user = Users::create([
            'association_id' => null,
            'role_id' => null,
            'statut_id' => $statutActif?->id,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'administrateur',
            'force_password_change' => false,
        ]);

        $this->journaliser('creation_super_admin', $user->id, ['email' => $user->email]);

        return back()->with('success', 'Super Administrateur créé avec succès.');
    }

    public function updateSuperAdmin(Request $request, $user)
    {
        $this->checkSuperAdmin();

        $cible = Users::withTrashed()->whereNull('association_id')->findOrFail($user);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')->whereNull('deleted_at')->ignore($cible->id),
            ],
            'password' => 'nullable|string|min:8',
        ], [
            'email.unique' => 'Cette adresse email est déjà utilisée.',
        ]);

        $donnees = [
            'name' => $validated['name'],
            'email' => $validated['email'],
        ];

        if (! empty($validated['password'])) {
            $donnees['password'] = Hash::make($validated['password']);
            $donnees['force_password_change'] = false;
        }

        $cible->update($donnees);

        $this->journaliser('modification_super_admin', $cible->id, ['email' => $cible->email]);

        return back()->with('success', 'Super Administrateur mis à jour.');
    }

    public function toggleSuperAdmin($user)
    {
        $this->checkSuperAdmin();

        $cible = Users::withTrashed()->whereNull('association_id')->findOrFail($user);

        if ($cible->id === Auth::id()) {
            return back()->with('error', 'Vous ne pouvez pas désactiver votre propre compte.');
        }

        if ($cible->trashed()) {
            return back()->with('error', 'Ce compte est supprimé. Restaurez-le avant de changer son statut.');
        }

        $actif = AccountStatus::isUserAllowed($cible);
        $code = $actif ? 'desactive' : 'actif';
        $statut = $this->statutGlobalParCode($code);

        if (! $statut) {
            return back()->with('error', "Le statut « {$code} » est introuvable. Vérifiez les statuts utilisateurs globaux.");
        }

        $cible->update(['statut_id' => $statut->id]);

        $this->journaliser(
            $actif ? 'desactivation_super_admin' : 'activation_super_admin',
            $cible->id,
            ['email' => $cible->email, 'statut' => $code]
        );

        return back()->with('success', $actif
            ? 'Super Administrateur désactivé.'
            : 'Super Administrateur activé.');
    }

    public function destroySuperAdmin($user)
    {
        $this->checkSuperAdmin();

        $cible = Users::withTrashed()->whereNull('association_id')->findOrFail($user);

        if ($cible->id === Auth::id()) {
            return back()->with('error', 'Vous ne pouvez pas supprimer votre propre compte.');
        }

        if ($cible->trashed()) {
            return back()->with('error', 'Ce compte est déjà supprimé.');
        }

        $cible->delete();

        $this->journaliser('suppression_super_admin', $cible->id, ['email' => $cible->email]);

        return back()->with('success', 'Super Administrateur supprimé (suppression logique).');
    }

    public function restoreSuperAdmin($user)
    {
        $this->checkSuperAdmin();

        $cible = Users::withTrashed()->whereNull('association_id')->findOrFail($user);

        if (! $cible->trashed()) {
            return back()->with('info', 'Ce compte est déjà actif.');
        }

        $cible->restore();

        $statutActif = $this->statutGlobalParCode('actif');
        if ($statutActif) {
            $cible->update(['statut_id' => $statutActif->id]);
        }

        $this->journaliser('restauration_super_admin', $cible->id, ['email' => $cible->email]);

        return back()->with('success', 'Super Administrateur restauré.');
    }

    private function statutGlobalParCode(string $code): ?StatutUser
    {
        return StatutUser::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('code_statut', $code)
            ->first();
    }

    private function journaliser(string $action, int $modelId, array $valeurs = [], string $modelType = 'User'): void
    {
        AuditLog::create([
            'association_id' => null,
            'user_id' => Auth::id(),
            'action' => $action,
            'model_type' => $modelType,
            'model_id' => $modelId,
            'nouvelles_valeurs' => $valeurs,
            'ip_address' => request()->ip(),
        ]);
    }

    /**
     * Journal d'audit (Super Admin) : recherche, filtres, tri et pagination.
     */
    public function auditLogs(Request $request)
    {
        $this->checkSuperAdmin();

        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $search = trim((string) $request->input('search', ''));
        $associationId = $request->input('association_id');
        $userId = $request->input('user_id');
        $roleId = $request->input('role_id');
        $action = $request->input('action');
        $module = $request->input('model_type');
        $dateDebut = $request->input('date_debut');
        $dateFin = $request->input('date_fin');

        $sort = (string) $request->input('sort', 'created_at');
        if (! in_array($sort, ['created_at', 'action', 'model_type', 'ip_address', 'id'], true)) {
            $sort = 'created_at';
        }
        $direction = strtolower((string) $request->input('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query = AuditLog::with(['user', 'association']);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('action', 'like', "%{$search}%")
                    ->orWhere('model_type', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($u) use ($search) {
                        $u->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->orWhereHas('association', fn ($a) => $a->where('nom', 'like', "%{$search}%"));
            });
        }

        if (! empty($associationId)) {
            $query->where('association_id', $associationId);
        }

        if (! empty($userId)) {
            $query->where('user_id', $userId);
        }

        if (! empty($roleId)) {
            $role = Role::withoutGlobalScopes()->whereNull('deleted_at')->find($roleId);
            if ($role) {
                // Un rôle d'association peut remplacer un rôle global de même nom :
                // on filtre par nom pour retrouver tous les utilisateurs concernés.
                $roleIds = Role::withoutGlobalScopes()
                    ->where('nom', $role->nom)
                    ->pluck('id');

                $query->whereHas('user', function ($u) use ($role, $roleIds) {
                    $u->whereIn('role_id', $roleIds)->orWhere('role', $role->nom);
                });
            }
        }

        if (! empty($action)) {
            $query->where('action', $action);
        }

        if (! empty($module)) {
            $query->where('model_type', $module);
        }

        if (! empty($dateDebut)) {
            $query->whereDate('created_at', '>=', $dateDebut);
        }

        if (! empty($dateFin)) {
            $query->whereDate('created_at', '<=', $dateFin);
        }

        $logs = $query
            ->orderBy($sort, $direction)
            ->orderBy('id', 'desc')
            ->paginate($perPage)
            ->withQueryString();

        return Inertia::render('SuperAdmin/AuditLogs/Index', [
            'logs' => $logs,
            'associations' => Association::orderBy('nom')->get(['id', 'nom']),
            'users' => Users::orderBy('name')->get(['id', 'name', 'email', 'association_id']),
            'roles' => Role::withoutGlobalScopes()
                ->whereNull('deleted_at')
                ->orderBy('nom')
                ->get(['id', 'nom', 'association_id']),
            'actions' => AuditLog::query()->select('action')->distinct()->orderBy('action')->pluck('action')->filter()->values(),
            'modules' => AuditLog::query()->select('model_type')->whereNotNull('model_type')->distinct()->orderBy('model_type')->pluck('model_type')->filter()->values(),
            'filters' => [
                'search' => $search,
                'association_id' => $associationId,
                'user_id' => $userId,
                'role_id' => $roleId,
                'action' => $action,
                'model_type' => $module,
                'date_debut' => $dateDebut,
                'date_fin' => $dateFin,
                'sort' => $sort,
                'direction' => $direction,
                'per_page' => $perPage,
            ],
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
            'code_piece' => 'required|string|max:50',
            'nom_piece' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
        ]);

        $piece = TypePieceIdentite::create([
            'association_id' => null, // Pièce globale prédéfinie
            'code_piece' => strtoupper(trim($validated['code_piece'])),
            'nom_piece' => $validated['nom_piece'],
            'description' => $validated['description'] ?? null,
            'statut' => true,
        ]);

        $this->journaliser('creation_type_piece_global', $piece->id, [
            'code_piece' => $piece->code_piece,
            'nom_piece' => $piece->nom_piece,
        ], 'TypePieceIdentite');

        return back()->with('success', 'Nouveau type de pièce de base enregistré.');
    }

    public function updateTypePiece(Request $request, $id)
    {
        $this->checkSuperAdmin();

        $piece = TypePieceIdentite::withoutGlobalScopes()->findOrFail($id);

        $validated = $request->validate([
            'nom_piece' => 'sometimes|required|string|max:100',
            'description' => 'nullable|string|max:255',
            'statut' => 'sometimes|required|boolean',
        ]);

        $piece->update($validated);

        $this->journaliser('modification_type_piece_global', $piece->id, [
            'nom_piece' => $piece->nom_piece,
            'description' => $piece->description,
            'statut' => (bool) $piece->statut,
        ], 'TypePieceIdentite');

        return back()->with('success', 'Type de pièce mis à jour avec succès.');
    }

    /**
     * Gestion des Moyens de Paiement (Super Admin - Globaux pour toutes les associations)
     */
    public function moyensPaiement()
    {
        $this->checkSuperAdmin();

        $moyens = MoyenPaiement::where(function ($q) {
            $q->where('est_global', true)->orWhereNull('association_id');
        })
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
            'nom_paiement' => 'required|string|max:120',
            'description' => 'nullable|string',
            'type_paiement' => 'required|in:en_ligne,manuel',
            'fournisseur' => 'required|in:cinetpay,manuel',
            'statut' => 'nullable|in:actif,inactif',
        ]);

        $moyen = MoyenPaiement::create([
            'association_id' => null,
            'code_paiement' => strtoupper(trim($validated['code_paiement'])),
            'nom_paiement' => $validated['nom_paiement'],
            'description' => $validated['description'] ?? null,
            'type_paiement' => $validated['type_paiement'],
            'fournisseur' => $validated['fournisseur'],
            'est_global' => true,
            'statut' => $validated['statut'] ?? 'actif',
        ]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'creation_moyen_paiement_global',
            'model_type' => 'MoyenPaiement',
            'model_id' => $moyen->id,
            'nouvelles_valeurs' => $moyen->toArray(),
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Moyen de paiement global créé avec succès.');
    }

    public function updateMoyenPaiement(Request $request, MoyenPaiement $moyen)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'nom_paiement' => 'sometimes|required|string|max:120',
            'description' => 'nullable|string',
            'type_paiement' => 'sometimes|required|in:en_ligne,manuel',
            'fournisseur' => 'sometimes|required|in:cinetpay,manuel',
            'statut' => 'sometimes|required|in:actif,inactif',
        ]);

        $moyen->update($validated);

        $this->journaliser('modification_moyen_paiement_global', $moyen->id, [
            'nom_paiement' => $moyen->nom_paiement,
            'statut' => $moyen->statut,
        ], 'MoyenPaiement');

        return back()->with('success', 'Moyen de paiement mis à jour.');
    }

    public function toggleMoyenPaiement(MoyenPaiement $moyen)
    {
        $this->checkSuperAdmin();

        $nouveauStatut = $moyen->statut === 'actif' ? 'inactif' : 'actif';
        $moyen->update(['statut' => $nouveauStatut]);

        $this->journaliser(
            $nouveauStatut === 'actif' ? 'activation_moyen_paiement_global' : 'desactivation_moyen_paiement_global',
            $moyen->id,
            ['nom_paiement' => $moyen->nom_paiement, 'statut' => $nouveauStatut],
            'MoyenPaiement'
        );

        return back()->with('success', 'Statut du moyen de paiement mis à jour.');
    }

    /**
     * Super Admin : Gestion centralisée des Devises
     */
    public function devises()
    {
        $this->checkSuperAdmin();

        $devises = Devise::whereNull('association_id')
            ->orderBy('code_devise')
            ->get();

        return Inertia::render('SuperAdmin/Devises/Index', [
            'devises' => $devises,
        ]);
    }

    public function storeDevise(Request $request)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'code_devise' => 'required|string|max:10',
            'nom_devise' => 'required|string|max:100',
            'symbole' => 'nullable|string|max:20',
            'supporte_cinetpay' => 'boolean',
            'statut' => 'nullable|in:actif,inactif',
        ]);

        $code = strtoupper(trim($validated['code_devise']));
        if (Devise::whereNull('association_id')->where('code_devise', $code)->exists()) {
            return back()->with('error', "La devise {$code} existe déjà dans le référentiel plateforme.");
        }

        $devise = Devise::create([
            'association_id' => null,
            'code_devise' => $code,
            'nom_devise' => $validated['nom_devise'],
            'symbole' => $validated['symbole'] ?? $code,
            'supporte_cinetpay' => $request->boolean('supporte_cinetpay', true),
            'statut' => $validated['statut'] ?? 'actif',
            'est_defaut' => false,
        ]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'creation_devise_globale',
            'model_type' => 'Devise',
            'model_id' => $devise->id,
            'nouvelles_valeurs' => $devise->toArray(),
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "Devise {$code} ajoutée au référentiel.");
    }

    public function updateDevise(Request $request, Devise $devise)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'nom_devise' => 'required|string|max:100',
            'symbole' => 'nullable|string|max:20',
            'supporte_cinetpay' => 'boolean',
            'statut' => 'sometimes|in:actif,inactif',
        ]);

        $devise->update([
            'nom_devise' => $validated['nom_devise'],
            'symbole' => $validated['symbole'] ?? $devise->symbole,
            'supporte_cinetpay' => $request->boolean('supporte_cinetpay', $devise->supporte_cinetpay),
            'statut' => $validated['statut'] ?? $devise->statut,
        ]);

        $this->journaliser('modification_devise_globale', $devise->id, [
            'code_devise' => $devise->code_devise,
            'nom_devise' => $devise->nom_devise,
            'statut' => $devise->statut,
        ], 'Devise');

        return back()->with('success', "Devise {$devise->code_devise} mise à jour.");
    }

    public function toggleDevise(Devise $devise)
    {
        $this->checkSuperAdmin();

        $nouveauStatut = $devise->statut === 'actif' ? 'inactif' : 'actif';
        $devise->update(['statut' => $nouveauStatut]);

        $this->journaliser(
            $nouveauStatut === 'actif' ? 'activation_devise_globale' : 'desactivation_devise_globale',
            $devise->id,
            ['code_devise' => $devise->code_devise, 'statut' => $nouveauStatut],
            'Devise'
        );

        return back()->with('success', "Statut de la devise {$devise->code_devise} mis à jour.");
    }

    /**
     * Super Admin : Gestion des formules d'abonnement
     */
    public function abonnements(Request $request)
    {
        $this->checkSuperAdmin();

        $abonnements = Abonnement::withCount(['souscriptions', 'associationAbonnements'])
            ->with(['souscriptions' => fn ($q) => $q->with('cleAcces')->latest()->limit(5)])
            ->orderBy('montant', 'asc')
            ->paginate(PerPage::resolve($request))
            ->withQueryString();

        return Inertia::render('SuperAdmin/Abonnements/Index', [
            'abonnements' => $abonnements,
        ]);
    }

    public function storeAbonnement(Request $request)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'nom' => 'required|string|max:120',
            'description' => 'nullable|string',
            'montant' => 'required|numeric|min:0',
            'duree_mois' => 'required|integer|min:1',
            'frais_gestion_cycle' => 'required|numeric|min:0',
        ]);

        $abonnement = Abonnement::create([
            'nom' => $validated['nom'],
            'description' => $validated['description'] ?? null,
            'montant' => $validated['montant'],
            'duree_mois' => $validated['duree_mois'],
            'frais_gestion_cycle' => $validated['frais_gestion_cycle'],
            'statut' => 'actif',
        ]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'creation_abonnement',
            'model_type' => 'Abonnement',
            'model_id' => $abonnement->id,
            'nouvelles_valeurs' => $abonnement->toArray(),
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Formule d\'abonnement créée avec succès.');
    }

    public function updateAbonnement(Request $request, Abonnement $abonnement)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'nom' => 'required|string|max:120',
            'description' => 'nullable|string',
            'montant' => 'required|numeric|min:0',
            'duree_mois' => 'required|integer|min:1',
            'frais_gestion_cycle' => 'required|numeric|min:0',
        ]);

        $anciennes = $abonnement->toArray();
        $abonnement->update($validated);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'modification_abonnement',
            'model_type' => 'Abonnement',
            'model_id' => $abonnement->id,
            'anciennes_valeurs' => $anciennes,
            'nouvelles_valeurs' => $validated,
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Formule d\'abonnement mise à jour.');
    }

    public function toggleAbonnement(Request $request, Abonnement $abonnement)
    {
        $this->checkSuperAdmin();

        $nouveauStatut = $abonnement->statut === 'actif' ? 'inactif' : 'actif';
        $abonnement->update(['statut' => $nouveauStatut]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'modification_abonnement',
            'model_type' => 'Abonnement',
            'model_id' => $abonnement->id,
            'nouvelles_valeurs' => ['statut' => $nouveauStatut],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Statut de l\'abonnement mis à jour.');
    }

    /**
     * Super Admin : Liste des souscriptions vendues & gestion des clés
     */
    public function souscriptions(Request $request)
    {
        $this->checkSuperAdmin();

        $souscriptions = SouscriptionAbonnement::with(['abonnement', 'cleAcces.association'])
            ->latest('id')
            ->paginate(PerPage::resolve($request))
            ->withQueryString();

        $abonnements = Abonnement::where('statut', 'actif')
            ->orderBy('montant', 'asc')
            ->get();

        return Inertia::render('SuperAdmin/Souscriptions/Index', [
            'souscriptions' => $souscriptions,
            'abonnements' => $abonnements,
        ]);
    }

    public function storeSouscription(Request $request)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'abonnement_id' => 'required|exists:abonnements,id',
            'nom' => 'required|string|max:120',
            'prenom' => 'required|string|max:120',
            'email' => 'required|email|max:190',
            'telephone' => 'required|string|max:40',
        ]);

        $abonnement = Abonnement::findOrFail($validated['abonnement_id']);

        $cle = CleAcces::where('statut', 'non_utilise')
            ->whereDoesntHave('souscription')
            ->first();

        if (! $cle) {
            $codeCle = strtoupper(Str::random(5).'-'.Str::random(5).'-'.Str::random(5));
            $cle = CleAcces::create([
                'cle' => $codeCle,
                'statut' => 'non_utilise',
            ]);
        }

        $souscription = SouscriptionAbonnement::create([
            'abonnement_id' => $abonnement->id,
            'nom' => $validated['nom'],
            'prenom' => $validated['prenom'],
            'email' => $validated['email'],
            'telephone' => $validated['telephone'],
            'montant_paye' => $abonnement->montant,
            'reference_paiement' => 'ENT-'.strtoupper(Str::random(10)),
            'cle_acces_id' => $cle->id,
            'statut' => 'paye',
            'date_souscription' => now(),
        ]);

        try {
            MailNotification::route('mail', $validated['email'])
                ->notify(new SubscriptionAccessKeyNotification($cle->cle));
        } catch (\Throwable $e) {
            Log::info("Clé souscription entreprise pour {$validated['email']} : {$cle->cle}");
        }

        Notification::create([
            'type' => 'cle_envoyee',
            'titre' => 'Souscription enregistrée en entreprise',
            'message' => "Souscription {$abonnement->nom} enregistrée pour {$validated['prenom']} {$validated['nom']} ({$validated['email']}). Clé {$cle->cle} attribuée.",
            'lue' => false,
        ]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'souscription_abonnement',
            'model_type' => 'SouscriptionAbonnement',
            'model_id' => $souscription->id,
            'nouvelles_valeurs' => [
                'abonnement_id' => $abonnement->id,
                'email' => $validated['email'],
                'cle_acces_id' => $cle->id,
                'mode' => 'entreprise',
            ],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "Souscription enregistrée. Clé {$cle->cle} générée et envoyée à {$validated['email']}.");
    }

    public function renvoyerCleSouscription(Request $request, SouscriptionAbonnement $souscription)
    {
        $this->checkSuperAdmin();

        $souscription->load('cleAcces');
        if (! $souscription->cleAcces) {
            return back()->with('error', 'Aucune clé associée à cette souscription.');
        }

        try {
            MailNotification::route('mail', $souscription->email)
                ->notify(new SubscriptionAccessKeyNotification($souscription->cleAcces->cle));
        } catch (\Throwable $e) {
            Log::info("Renvoi clé pour {$souscription->email} : {$souscription->cleAcces->cle}");
        }

        Notification::create([
            'type' => 'cle_envoyee',
            'titre' => 'Clé d\'activation renvoyée',
            'message' => "La clé {$souscription->cleAcces->cle} a été renvoyée à {$souscription->email}.",
            'lue' => false,
        ]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'renvoi_cle',
            'model_type' => 'CleAcces',
            'model_id' => $souscription->cleAcces->id,
            'nouvelles_valeurs' => [
                'cle_acces_id' => $souscription->cleAcces->id,
                'souscription_id' => $souscription->id,
                'email' => $souscription->email,
            ],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "Clé {$souscription->cleAcces->cle} renvoyée à {$souscription->email}.");
    }

    public function regenererCleSouscription(Request $request, SouscriptionAbonnement $souscription)
    {
        $this->checkSuperAdmin();

        if ($souscription->cleAcces && $souscription->cleAcces->statut === 'utilise') {
            return back()->with('error', 'Impossible de régénérer : cette clé a déjà été utilisée pour créer une association.');
        }

        // Révoquer l'ancienne clé si elle existe
        if ($souscription->cleAcces) {
            $souscription->cleAcces->update(['statut' => 'revoque']);
            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'revocation_cle',
                'model_type' => 'CleAcces',
                'model_id' => $souscription->cleAcces->id,
                'nouvelles_valeurs' => ['statut' => 'revoque', 'motif' => 'Régénération'],
                'ip_address' => $request->ip(),
            ]);
        }

        $codeCle = strtoupper(Str::random(5).'-'.Str::random(5).'-'.Str::random(5));
        $nouvelleCle = CleAcces::create([
            'cle' => $codeCle,
            'statut' => 'non_utilise',
        ]);

        $souscription->update(['cle_acces_id' => $nouvelleCle->id]);

        Notification::create([
            'type' => 'cle_generee',
            'titre' => 'Nouvelle clé régénérée',
            'message' => "La clé {$nouvelleCle->cle} a été régénérée pour {$souscription->email}.",
            'lue' => false,
        ]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'generation_cle',
            'model_type' => 'CleAcces',
            'model_id' => $nouvelleCle->id,
            'nouvelles_valeurs' => ['cle_acces_id' => $nouvelleCle->id, 'souscription_id' => $souscription->id],
            'ip_address' => $request->ip(),
        ]);

        try {
            MailNotification::route('mail', $souscription->email)
                ->notify(new SubscriptionAccessKeyNotification($nouvelleCle->cle));
        } catch (\Throwable $e) {
            Log::info("Clé régénérée pour {$souscription->email} : {$nouvelleCle->cle}");
        }

        return back()->with('success', "Nouvelle clé {$nouvelleCle->cle} générée et envoyée à {$souscription->email}.");
    }

    /**
     * Écran d'historique du consentement et des interventions assistance.
     */
    public function assistance(Request $request)
    {
        $this->checkSuperAdmin();

        $demandes = DemandeAssistance::withoutGlobalScopes()
            ->with(['association', 'superAdmin', 'repondeur', 'autorisation'])
            ->latest('id')
            ->paginate(PerPage::resolve($request), ['*'], 'demandes_page')
            ->withQueryString();

        $autorisations = AutorisationAssistance::withoutGlobalScopes()
            ->with(['association', 'superAdmin', 'demande'])
            ->latest('id')
            ->paginate(PerPage::resolve($request), ['*'], 'autorisations_page')
            ->withQueryString();

        $interventions = AuditLog::with(['user', 'association'])
            ->where(function ($query) {
                $query->where('model_type', 'Assistance')
                    ->orWhere('action', 'like', 'assistance_%')
                    ->orWhere('action', 'action_assistance');
            })
            ->latest('id')
            ->take(100)
            ->get();

        $demandesEnAttente = DemandeAssistance::withoutGlobalScopes()
            ->where('statut', DemandeAssistance::STATUT_EN_ATTENTE)
            ->count();

        return Inertia::render('SuperAdmin/Assistance/Index', [
            'demandes' => $demandes,
            'autorisations' => $autorisations,
            'interventions' => $interventions,
            'demandesEnAttente' => $demandesEnAttente,
            'dureeHeures' => ParametrePlateforme::dureeAssistanceHeures(),
        ]);
    }

    /**
     * Le Super Administrateur demande l'autorisation d'accéder à une association.
     * Aucun accès n'est ouvert à ce stade : l'association doit accepter.
     */
    public function demanderAssistance(Request $request, Association $association)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'motif' => 'required|string|max:1000',
            'type_assistance' => 'required|in:lecture_seule,complete',
        ], [
            'motif.required' => "Le motif de la demande d'assistance est obligatoire.",
            'type_assistance.required' => "Le type d'assistance est obligatoire.",
        ]);

        $service = app(AssistanceService::class);

        $existante = DemandeAssistance::withoutGlobalScopes()
            ->where('association_id', $association->id)
            ->where('super_admin_id', Auth::id())
            ->where('statut', DemandeAssistance::STATUT_EN_ATTENTE)
            ->first();

        if ($existante) {
            return back()->with('error', "Une demande d'assistance est déjà en attente pour cette association. Attendez la réponse de son administrateur.");
        }

        $autorisationActive = AutorisationAssistance::withoutGlobalScopes()
            ->where('association_id', $association->id)
            ->where('super_admin_id', Auth::id())
            ->where('statut', AutorisationAssistance::STATUT_ACTIVE)
            ->where('date_expiration', '>', now())
            ->first();

        if ($autorisationActive) {
            return back()->with('error', "Vous disposez déjà d'une autorisation active sur cette association jusqu'au ".$autorisationActive->date_expiration?->format('d/m/Y H:i').'.');
        }

        $demande = $service->creerDemande(
            $association,
            Auth::user(),
            trim($validated['motif']),
            $validated['type_assistance'],
        );

        return back()->with(
            'success',
            "Demande d'assistance envoyée à {$association->nom}. L'administrateur principal a été notifié par email. Vous pourrez entrer en mode assistance après acceptation."
        );
    }

    /**
     * Entrer en mode assistance après acceptation de l'association.
     */
    public function entrerAssistance(Request $request, AutorisationAssistance $autorisation)
    {
        $this->checkSuperAdmin();

        if ((int) $autorisation->super_admin_id !== (int) Auth::id()) {
            abort(403, "Cette autorisation d'assistance ne vous appartient pas.");
        }

        $service = app(AssistanceService::class);

        if ($autorisation->date_fin_utilisation !== null) {
            return redirect('/super-admin/assistance')->with(
                'error',
                "Cette autorisation a déjà été consommée par une sortie du mode assistance. Une nouvelle demande doit être acceptée par l'association.",
            );
        }

        $autorisation = $service->autorisationValide($autorisation->id);

        if (! $autorisation) {
            return redirect('/super-admin/assistance')
                ->with('error', "Cette autorisation est expirée, révoquée ou déjà terminée. Une nouvelle demande doit être acceptée par l'association.");
        }

        $request->session()->put('assistance_association_id', $autorisation->association_id);
        $request->session()->put('assistance_autorisation_id', $autorisation->id);
        $request->session()->put('assistance_type', $autorisation->type_assistance);
        $request->session()->put('assistance_expires_at', $autorisation->date_expiration?->toIso8601String());
        $request->session()->put('assistance_started_at', now()->toIso8601String());

        if (! $autorisation->date_debut_utilisation) {
            $autorisation->update(['date_debut_utilisation' => now()]);
        }

        $association = $autorisation->association;

        $service->journaliser(
            'assistance_entrer',
            $autorisation->id,
            $autorisation->association_id,
            Auth::id(),
            [
                'autorisation_assistance_id' => $autorisation->id,
                'association_id' => $autorisation->association_id,
                'association_nom' => $association?->nom,
                'super_admin_id' => Auth::id(),
                'super_admin_nom' => Auth::user()?->name,
                'type_assistance' => $autorisation->type_assistance,
                'date_expiration' => $autorisation->date_expiration?->toIso8601String(),
                'horodatage' => now()->toIso8601String(),
            ],
        );

        $service->notifierAssociation(
            $autorisation->association_id,
            null,
            'assistance_entree',
            'Entrée en mode assistance',
            sprintf(
                '%s est entré en mode assistance (%s) sur votre association. Toutes ses actions sont journalisées. Fin prévue le %s.',
                Auth::user()?->name ?? 'Un Super Administrateur',
                $autorisation->libelleType(),
                $autorisation->date_expiration?->format('d/m/Y H:i'),
            ),
        );

        return redirect('/dashboard')->with(
            'success',
            "Mode assistance activé sur {$association?->nom}. ".($autorisation->estLectureSeule()
                ? 'Vous êtes en lecture seule.'
                : 'Vous disposez des droits complets.')
        );
    }

    /**
     * Quitter le mode assistance.
     */
    public function quitterAssistance(Request $request)
    {
        $this->checkSuperAdmin();

        $autorisationId = $request->session()->get('assistance_autorisation_id');
        $assocId = $request->session()->get('assistance_association_id');

        if ($assocId) {
            $association = Association::find((int) $assocId);
            $autorisation = $autorisationId
                ? AutorisationAssistance::withoutGlobalScopes()->find((int) $autorisationId)
                : null;

            if ($autorisation) {
                $fin = $autorisation->date_fin_utilisation ?: now();

                $modifications = ['date_fin_utilisation' => $fin];

                // La sortie explicite consomme l'autorisation : elle ne pourra
                // plus servir à ré-entrer en assistance.
                if ($autorisation->statut === AutorisationAssistance::STATUT_ACTIVE) {
                    $modifications['statut'] = AutorisationAssistance::STATUT_TERMINEE;
                }

                $autorisation->update($modifications);
            }

            app(AssistanceService::class)->journaliser(
                'assistance_quitter',
                $autorisation?->id ?? (int) $assocId,
                (int) $assocId,
                Auth::id(),
                [
                    'autorisation_assistance_id' => $autorisation?->id,
                    'association_id' => (int) $assocId,
                    'association_nom' => $association?->nom,
                    'super_admin_id' => Auth::id(),
                    'super_admin_nom' => Auth::user()?->name,
                    'type_assistance' => $autorisation?->type_assistance,
                    'statut' => $autorisation?->statut,
                    'date_debut_utilisation' => $autorisation?->date_debut_utilisation?->toIso8601String(),
                    'date_fin_utilisation' => $autorisation?->date_fin_utilisation?->toIso8601String(),
                    'duree_utilisation_minutes' => $autorisation?->date_debut_utilisation
                        ? (int) $autorisation->date_debut_utilisation->diffInMinutes($autorisation->date_fin_utilisation ?? now())
                        : null,
                    'horodatage' => now()->toIso8601String(),
                ],
            );

            app(AssistanceService::class)->notifierAssociation(
                (int) $assocId,
                null,
                'assistance_sortie',
                'Sortie du mode assistance',
                sprintf(
                    "%s a quitté le mode assistance sur votre association. L'autorisation temporaire est terminée et ne peut plus être réutilisée.",
                    Auth::user()?->name ?? 'Un Super Administrateur',
                ),
            );
        }

        $request->session()->forget([
            'assistance_association_id',
            'assistance_autorisation_id',
            'assistance_type',
            'assistance_expires_at',
            'assistance_started_at',
        ]);

        return redirect('/super-admin/assistance')
            ->with('success', "Mode assistance terminé. Vous êtes revenu à la plateforme. Pour revenir sur cette association, une nouvelle demande d'assistance devra être acceptée par l'association.");
    }

    /**
     * Annuler une demande d'assistance encore en attente.
     */
    public function annulerDemandeAssistance(Request $request, DemandeAssistance $demande)
    {
        $this->checkSuperAdmin();

        if ((int) $demande->super_admin_id !== (int) Auth::id()) {
            abort(403, 'Cette demande ne vous appartient pas.');
        }

        if (! $demande->estEnAttente()) {
            return back()->with('error', "Cette demande n'est plus en attente.");
        }

        $demande->update([
            'statut' => DemandeAssistance::STATUT_ANNULEE,
            'date_reponse' => now(),
        ]);

        app(AssistanceService::class)->journaliser(
            'assistance_annulation',
            $demande->id,
            $demande->association_id,
            Auth::id(),
            [
                'demande_assistance_id' => $demande->id,
                'association_id' => $demande->association_id,
                'super_admin_id' => Auth::id(),
                'statut' => $demande->statut,
                'horodatage' => now()->toIso8601String(),
            ],
        );

        return back()->with('success', "Demande d'assistance annulée.");
    }

    public function revoquerCleSouscription(Request $request, SouscriptionAbonnement $souscription)
    {
        $this->checkSuperAdmin();

        if (! $souscription->cleAcces) {
            return back()->with('error', 'Aucune clé à révoquer.');
        }

        $souscription->cleAcces->update(['statut' => 'revoque']);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'revocation_cle',
            'model_type' => 'CleAcces',
            'model_id' => $souscription->cleAcces->id,
            'nouvelles_valeurs' => ['statut' => 'revoque', 'souscription_id' => $souscription->id],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Clé révoquée avec succès.');
    }
}
