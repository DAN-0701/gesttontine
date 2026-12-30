<?php

namespace Modules\Gestionnaire\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Users;
use App\Notifications\SubscriptionAccessKeyNotification;
use App\Services\TemporaryPasswordService;
use App\Support\AccountStatus;
use App\Support\PeriodeStatistique;
use App\Support\PerPage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification as MailNotification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Modules\Abonnement\Http\Controllers\AbonnementController;
use Modules\Abonnement\Models\Abonnement;
use Modules\Abonnement\Models\SouscriptionAbonnement;
use Modules\Abonnement\Services\StatistiquesAbonnementService;
use Modules\Association\Models\Association;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\CleAcces;
use Modules\Association\Models\Devise;
use Modules\Association\Models\MoyenPaiement;
use Modules\Association\Models\ParametrePenalite;
use Modules\Association\Models\ParametrePlateforme;
use Modules\Association\Models\Periodicite;
use Modules\Association\Models\Permission;
use Modules\Association\Models\Role;
use Modules\Association\Models\RolePermission;
use Modules\Association\Models\StatutMembre;
use Modules\Association\Models\StatutUser;
use Modules\Association\Models\TypePieceIdentite;
use Modules\Association\Models\UserPermission;
use Modules\Association\Services\StatistiquesAssociationService;
use Modules\Cotisation\Models\Paiements;
use Modules\Cotisation\Services\Gateways\PaymentGatewayManager;
use Modules\Cycle\Models\cycle as Cycle;
use Modules\Gestionnaire\Models\Notification;
use Modules\Gestionnaire\Services\AssociationCreationService;
use Modules\Members\Models\members as Member;

class PlatformAdminController extends Controller
{
    private const PLATFORM_ADMIN_MANAGEMENT_PERMISSIONS = [
        'voir_administrateurs_plateforme',
        'creer_administrateur_plateforme',
        'modifier_administrateur_plateforme',
        'activer_desactiver_administrateur_plateforme',
        'gerer_permissions_administrateur_plateforme',
    ];

    private function checkSuperAdmin()
    {
        $user = Auth::user();
        if (! $user || ! $user->isSuperAdmin()) {
            abort(403, 'Accès réservé au Super Administrateur de la plateforme.');
        }
    }

    /**
     * L'Administrateur plateforme ne peut jamais modifier ses propres
     * permissions, celles du Super Admin, ni créer d'autre compte ou rôle
     * disposant de droits de niveau plateforme.
     *
     * @param  list<int|string>  $permissionIds
     */
    private function assertNoSelfOrPlatformPrivilegeEscalation(?Role $role = null, ?string $nom = null, array $permissionIds = []): void
    {
        $user = Auth::user();
        if (! $user || $user->isSuperAdmin()) {
            return;
        }

        $nomNormalise = $nom !== null ? strtolower(trim($nom)) : null;
        if (
            ($role && in_array($role->nom, ['platform_admin', 'super_admin'], true))
            || ($nomNormalise !== null && in_array($nomNormalise, ['platform_admin', 'super_admin'], true))
        ) {
            abort(403, 'La gestion des rôles plateforme et Super Admin est réservée au Super Administrateur.');
        }

        if ($permissionIds !== [] && Permission::withoutGlobalScopes()
            ->whereIn('id', $permissionIds)
            ->where('nom', 'like', '%_plateforme')
            ->exists()
        ) {
            abort(403, 'L\'attribution de permissions de niveau plateforme est réservée au Super Administrateur.');
        }
    }

    /**
     * Autorise le Super Administrateur (tout accès) ou un Administrateur
     * plateforme disposant d'au moins une des permissions déléguées indiquées.
     */
    private function checkPlatformAccess(string ...$permissions): void
    {
        $user = Auth::user();
        if (! $user) {
            abort(403, 'Accès réservé au Super Administrateur de la plateforme.');
        }

        if ($user->isSuperAdmin()) {
            return;
        }

        if ($user->isPlatformAdmin()) {
            foreach ($permissions as $permission) {
                if ($user->hasPermission($permission)) {
                    return;
                }
            }
        }

        abort(403, 'Accès non autorisé pour ce compte plateforme.');
    }

    /**
     * Dashboard Super Admin / Administrateur Plateforme
     */
    public function dashboard(Request $request)
    {
        $this->checkPlatformAccess('consulter_statistiques_plateforme');

        $periode = PeriodeStatistique::resoudre($request->only([
            'periode', 'reference', 'annee', 'trimestre', 'date_debut', 'date_fin',
        ]));

        $statistiquesAbonnement = new StatistiquesAbonnementService;
        $statistiquesAssociation = new StatistiquesAssociationService;

        $montantSouscriptions = (float) SouscriptionAbonnement::where('statut', 'paye')->sum('montant_paye');
        $montantFraisCotisation = (float) Cycle::withoutGlobalScopes()
            ->whereIn('statut', ['actif', 'termine'])
            ->sum('frais_gestion');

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
            'total_souscriptions' => SouscriptionAbonnement::where('statut', 'paye')->count(),
            'montant_souscriptions' => $montantSouscriptions,
            'montant_frais_cotisation' => $montantFraisCotisation,
            'montant_total' => $montantSouscriptions + $montantFraisCotisation,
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
            'statistiques' => [
                'revenus_par_formule' => $statistiquesAbonnement->revenusParFormule($periode),
                'evolution_revenus' => $statistiquesAbonnement->evolutionRevenus($periode),
                'inscriptions_associations' => $statistiquesAssociation->inscriptionsParPeriode($periode),
                'renouvellements' => $statistiquesAbonnement->renouvellements($periode),
            ],
            'filtresStatistiques' => $periode['filtres'],
            'recentAssociations' => $recentAssociations,
            'recentLogs' => $recentLogs,
        ]);
    }

    /**
     * Liste des associations
     */
    public function associations(Request $request)
    {
        $this->checkPlatformAccess('gerer_associations_plateforme');

        $query = Association::withCount(['members', 'cycles', 'users']);

        if ($request->has('search') && ! empty($request->search)) {
            $query->where('nom', 'like', '%'.$request->search.'%')
                ->orWhere('adresse', 'like', '%'.$request->search.'%');
        }

        if ($request->has('statut') && ! empty($request->statut)) {
            $query->where('statut', $request->statut);
        }

        $associations = $query->latest()->paginate(PerPage::resolve($request))->withQueryString();

        return Inertia::render('SuperAdmin/Associations/Index', [
            'associations' => $associations,
            'filters' => $request->only(['search', 'statut']),
            'activeAssociationId' => $request->session()->get('active_association_id')
                ? (int) $request->session()->get('active_association_id')
                : null,
        ]);
    }

    /**
     * Formulaire de création d'une association par le superadmin (client entreprise).
     * Reprend le modèle en 4 étapes de la création publique, avec la souscription
     * et le moyen de paiement dès la première étape.
     */
    public function showCreateAssociation()
    {
        $this->checkPlatformAccess('gerer_associations_plateforme');

        $adminRole = Role::premierRoleAssociation();

        return Inertia::render('SuperAdmin/Associations/Creer', [
            'abonnements' => Abonnement::where('statut', 'actif')->orderBy('montant')->get(),
            'moyensPaiement' => MoyenPaiement::pourAbonnement(true),
            'adminRole' => $adminRole ? [
                'id' => $adminRole->id,
                'nom' => $adminRole->nom,
                'description' => $adminRole->description,
            ] : null,
        ]);
    }

    /**
     * Crée l'association, la souscription et le compte administrateur.
     * Les paiements manuels (dont "main en main") sont finalisés immédiatement ;
     * les paiements en ligne redirigent vers CinetPay (ou son simulateur local).
     */
    public function storeCreateAssociation(
        Request $request,
        AssociationCreationService $creationService
    ) {
        $this->checkPlatformAccess('gerer_associations_plateforme');

        $validated = $request->validate([
            'abonnement_id' => 'required|exists:abonnements,id',
            'moyen_paiement_id' => 'required|exists:moyens_paiement,id',
            'souscripteur_nom' => 'required|string|max:120',
            'souscripteur_prenom' => 'nullable|string|max:120',
            'souscripteur_email' => 'required|email|max:190',
            'souscripteur_telephone' => 'nullable|string|max:40',
            'association_nom' => 'required|string|max:255',
            'association_adresse' => 'nullable|string|max:255',
            'association_moyen_paiement' => 'nullable|string|max:255',
            'admin_nom' => 'required|string|max:255',
            'admin_email' => 'required|email|max:190|unique:users,email',
            'contenu' => 'nullable|string',
            'contenu_organigramme' => 'nullable|string',
            'doc_charte' => 'nullable|file|mimes:pdf|max:10240',
            'doc_organigramme' => 'nullable|file|mimes:pdf|max:10240',
        ]);

        $result = $creationService->create([
            ...$validated,
            'doc_charte' => $request->file('doc_charte'),
            'doc_organigramme' => $request->file('doc_organigramme'),
            'user_id' => auth()->id(),
            'ip' => $request->ip(),
        ]);

        $souscription = $result['souscription'];

        if ($result['moyen']->type_paiement === 'manuel') {
            return redirect()->route('superadmin.associations')
                ->with('success', "Association {$result['association']->nom} créée. Souscription {$souscription->reference_paiement} réglée par {$result['moyen']->nom_paiement} ({$souscription->statut}).");
        }

        $paiement = PaymentGatewayManager::driver('cinetpay')->initiatePayment([
            'transaction_id' => $souscription->reference_paiement,
            'amount' => (float) $souscription->abonnement->montant,
            'currency' => config('services.cinetpay.currency', 'XOF'),
            'description' => "Souscription {$souscription->abonnement->nom} - GestTontine",
            'notify_url' => url('/api/abonnements/webhook'),
            'return_url' => url('/abonnements/retour?reference='.$souscription->reference_paiement),
            'channels' => 'ALL',
            'customer_id' => $souscription->id,
            'customer_name' => $souscription->nom,
            'customer_surname' => $souscription->prenom,
            'customer_email' => $souscription->email,
            'customer_phone_number' => $souscription->telephone,
            'metadata' => [
                'reference' => $souscription->reference_paiement,
                'abonnement_id' => $souscription->abonnement_id,
            ],
        ]);

        if (! $paiement['success']) {
            return back()->withErrors([
                'error' => $paiement['message'] ?? "Impossible d'initier le paiement CinetPay.",
            ]);
        }

        $url = ! empty($paiement['simulated'])
            ? url("/abonnements/simulate/{$souscription->reference_paiement}")
            : $paiement['payment_url'];

        return redirect()->away($url);
    }

    /**
     * Changer le statut d'une association (approuver, suspendre, réactiver)
     */
    public function updateAssociationStatut(Request $request, Association $association)
    {
        $this->checkPlatformAccess('gerer_associations_plateforme');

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
        $this->checkPlatformAccess('gerer_cles_acces_plateforme', 'gerer_associations_plateforme');

        $search = trim((string) $request->input('search', ''));
        $statut = trim((string) $request->input('statut', ''));

        $query = CleAcces::with('association')->latest();

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('cle', 'like', "%{$search}%")
                    ->orWhereHas('association', fn ($a) => $a->withoutGlobalScopes()->where('nom', 'like', "%{$search}%"));
            });
        }

        if (in_array($statut, ['non_utilise', 'utilise', 'revoque'], true)) {
            $query->where('statut', $statut);
        }

        $cles = $query->paginate(PerPage::resolve($request))->withQueryString();

        return Inertia::render('SuperAdmin/ClesAcces/Index', [
            'cles' => $cles,
            'filters' => [
                'search' => $search,
                'statut' => $statut,
            ],
        ]);
    }

    /**
     * Générer de nouvelles clés d'accès
     */
    public function storeCleAcces(Request $request)
    {
        $this->checkPlatformAccess('gerer_cles_acces_plateforme', 'gerer_associations_plateforme');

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
        $this->checkPlatformAccess('gerer_cles_acces_plateforme', 'gerer_associations_plateforme');

        if ($cle->statut === 'revoque') {
            return back()->with('success', 'Cette clé est déjà révoquée.');
        }

        $cle->update([
            'statut' => 'revoque',
        ]);

        $this->journaliser('revocation_cle', $cle->id, ['statut' => 'revoque'], 'CleAcces');

        return back()->with('success', 'Clé d\'accès révoquée avec succès.');
    }

    /**
     * Réactiver une clé d'accès révoquée.
     */
    public function reactiverCleAcces(CleAcces $cle)
    {
        $this->checkPlatformAccess('gerer_cles_acces_plateforme', 'gerer_associations_plateforme');

        if ($cle->statut !== 'revoque') {
            return back()->with('success', "Cette clé n'est pas révoquée.");
        }

        $nouveauStatut = $cle->association_id ? 'utilise' : 'non_utilise';
        $cle->update(['statut' => $nouveauStatut]);

        $this->journaliser('reactivation_cle_acces', $cle->id, ['statut' => $nouveauStatut], 'CleAcces');

        return back()->with('success', "Clé d'accès réactivée avec succès.");
    }

    /**
     * Liste globale des utilisateurs
     */
    public function utilisateurs(Request $request)
    {
        $this->checkPlatformAccess('gerer_comptes_plateforme');

        $search = trim((string) $request->input('search', ''));
        $associationId = $request->input('association_id');
        $role = trim((string) $request->input('role', ''));

        $query = Users::withoutGlobalScopes()
            ->with(['association', 'roleModel'])
            ->whereNotNull('association_id')
            ->latest('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhereHas('association', fn ($a) => $a->withoutGlobalScopes()->where('nom', 'like', "%{$search}%"));
            });
        }

        if ($associationId) {
            $query->where('association_id', (int) $associationId);
        }

        if ($role !== '') {
            $query->where(function ($q) use ($role) {
                $q->where('role', $role)
                    ->orWhereHas('roleModel', fn ($r) => $r->withoutGlobalScopes()->where('nom', $role));
            });
        }

        $users = $query->paginate(PerPage::resolve($request))->withQueryString();

        return Inertia::render('SuperAdmin/Utilisateurs/Index', [
            'users' => $users,
            'associations' => Association::orderBy('nom')->get(['id', 'nom']),
            'roles' => Role::withoutGlobalScopes()->whereNull('association_id')->where('nom', '!=', 'platform_admin')->orderBy('nom')->pluck('nom'),
            'filters' => [
                'search' => $search,
                'association_id' => $associationId ? (string) $associationId : '',
                'role' => $role,
            ],
        ]);
    }

    /**
     * Liste globale des membres
     */
    public function membres(Request $request)
    {
        $this->checkPlatformAccess('consulter_membres_plateforme', 'gerer_associations_plateforme', 'consulter_statistiques_plateforme');

        $search = trim((string) $request->input('search', ''));
        $associationId = $request->input('association_id');
        $statut = trim((string) $request->input('statut', ''));

        $query = Member::withoutGlobalScopes()
            ->with('association')
            ->latest('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('nom', 'like', "%{$search}%")
                    ->orWhere('prenom', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('telephone', 'like', "%{$search}%")
                    ->orWhereHas('association', fn ($a) => $a->withoutGlobalScopes()->where('nom', 'like', "%{$search}%"));
            });
        }

        if ($associationId) {
            $query->where('association_id', (int) $associationId);
        }

        if ($statut !== '') {
            $query->where('statut', $statut);
        }

        $members = $query->paginate(PerPage::resolve($request))->withQueryString();

        return Inertia::render('SuperAdmin/Membres/Index', [
            'members' => $members,
            'associations' => Association::orderBy('nom')->get(['id', 'nom']),
            'filters' => [
                'search' => $search,
                'association_id' => $associationId ? (string) $associationId : '',
                'statut' => $statut,
            ],
        ]);
    }

    /**
     * Liste globale des cycles
     */
    public function cycles(Request $request)
    {
        $this->checkPlatformAccess('consulter_cycles_plateforme', 'gerer_associations_plateforme', 'consulter_statistiques_plateforme');

        $search = trim((string) $request->input('search', ''));
        $associationId = $request->input('association_id');
        $statut = trim((string) $request->input('statut', ''));

        $query = Cycle::withoutGlobalScopes()
            ->with(['association', 'createur'])
            ->withCount('membres')
            ->latest('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('libelle', 'like', "%{$search}%")
                    ->orWhere('periodicite', 'like', "%{$search}%")
                    ->orWhereHas('association', fn ($a) => $a->withoutGlobalScopes()->where('nom', 'like', "%{$search}%"));
            });
        }

        if ($associationId) {
            $query->where('association_id', (int) $associationId);
        }

        if ($statut !== '') {
            $query->where('statut', $statut);
        }

        $cycles = $query->paginate(PerPage::resolve($request))->withQueryString();

        return Inertia::render('SuperAdmin/Cycles/Index', [
            'cycles' => $cycles,
            'associations' => Association::orderBy('nom')->get(['id', 'nom']),
            'filters' => [
                'search' => $search,
                'association_id' => $associationId ? (string) $associationId : '',
                'statut' => $statut,
            ],
        ]);
    }

    /**
     * Liste globale des paiements
     */
    public function paiements(Request $request)
    {
        $this->checkPlatformAccess('consulter_cotisations_plateforme', 'gerer_associations_plateforme', 'consulter_statistiques_plateforme');

        $search = trim((string) $request->input('search', ''));
        $associationId = $request->input('association_id');
        $statut = trim((string) $request->input('statut', ''));

        $query = Paiements::withoutGlobalScopes()
            ->with(['cotisation.tour.cycle', 'association'])
            ->latest('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('type_paiement', 'like', "%{$search}%")
                    ->orWhereHas('association', fn ($a) => $a->withoutGlobalScopes()->where('nom', 'like', "%{$search}%"))
                    ->orWhereHas('cotisation.tour.cycle', fn ($c) => $c->withoutGlobalScopes()->where('libelle', 'like', "%{$search}%"));
            });
        }

        if ($associationId) {
            $query->where('association_id', (int) $associationId);
        }

        if ($statut === 'valide') {
            $query->where('annule', false);
        } elseif ($statut === 'annule') {
            $query->where('annule', true);
        }

        $paiements = $query->paginate(PerPage::resolve($request))->withQueryString();

        return Inertia::render('SuperAdmin/Paiements/Index', [
            'paiements' => $paiements,
            'associations' => Association::orderBy('nom')->get(['id', 'nom']),
            'filters' => [
                'search' => $search,
                'association_id' => $associationId ? (string) $associationId : '',
                'statut' => $statut,
            ],
        ]);
    }

    /**
     * Paramètres de la Plateforme (valeurs par défaut)
     */
    /**
     * Configuration de l'application (nom/titre navigateur).
     */
    public function configurationApp()
    {
        $this->checkPlatformAccess('gerer_configuration_app_plateforme');

        $logo = ParametrePlateforme::valeur('app_logo');
        $moyensGlobaux = MoyenPaiement::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('statut', 'actif')
            ->where('code_paiement', '!=', 'MAIN_EN_MAIN')
            ->orderBy('plateforme_seulement')
            ->orderBy('type_paiement')
            ->orderBy('nom_paiement')
            ->get(['id', 'code_paiement', 'nom_paiement', 'type_paiement', 'fournisseur', 'plateforme_seulement']);

        $rawConfigured = ParametrePlateforme::valeur('abonnement_moyens_paiement_ids');
        $configuredIds = null;
        if ($rawConfigured !== null && $rawConfigured !== '') {
            $decoded = json_decode((string) $rawConfigured, true);
            if (is_array($decoded)) {
                $configuredIds = array_values(array_map('intval', $decoded));
            }
        }
        if ($configuredIds === null) {
            $configuredIds = $moyensGlobaux
                ->where('fournisseur', 'cinetpay')
                ->where('type_paiement', 'en_ligne')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();
        }

        return Inertia::render('SuperAdmin/ConfigurationApp/Index', [
            'appNom' => ParametrePlateforme::valeur('app_nom', config('app.name', 'Tontine')),
            'appLogo' => $logo ? asset('storage/'.ltrim($logo, '/')) : null,
            'moyensPaiementGlobaux' => $moyensGlobaux,
            'abonnementMoyensPaiementIds' => $configuredIds,
        ]);
    }

    public function updateConfigurationApp(Request $request)
    {
        $this->checkPlatformAccess('gerer_configuration_app_plateforme');

        $validated = $request->validate([
            'app_nom' => 'required|string|max:80',
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp,svg|max:2048',
            'remove_logo' => 'nullable|boolean',
            'abonnement_moyens_paiement_ids' => 'nullable|array',
            'abonnement_moyens_paiement_ids.*' => 'integer|exists:moyens_paiement,id',
        ]);

        $ancien = ParametrePlateforme::valeur('app_nom', config('app.name', 'Tontine'));
        ParametrePlateforme::definir('app_nom', trim($validated['app_nom']));

        $ancienLogo = ParametrePlateforme::valeur('app_logo');
        $nouveauLogo = $ancienLogo;

        if ($request->boolean('remove_logo') && $ancienLogo) {
            Storage::disk('public')->delete($ancienLogo);
            ParametrePlateforme::definir('app_logo', null);
            $nouveauLogo = null;
        }

        if ($request->hasFile('logo')) {
            if ($ancienLogo) {
                Storage::disk('public')->delete($ancienLogo);
            }
            $nouveauLogo = $request->file('logo')->store('app-branding', 'public');
            ParametrePlateforme::definir('app_logo', $nouveauLogo);
        }

        $anciensMoyens = ParametrePlateforme::valeur('abonnement_moyens_paiement_ids');
        $selectedIds = collect($validated['abonnement_moyens_paiement_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $validGlobalIds = MoyenPaiement::withoutGlobalScopes()
            ->whereNull('association_id')
            ->whereIn('id', $selectedIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        ParametrePlateforme::definir('abonnement_moyens_paiement_ids', json_encode($validGlobalIds));

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'modification_configuration_app',
            'model_type' => 'ParametrePlateforme',
            'nouvelles_valeurs' => [
                'app_nom' => trim($validated['app_nom']),
                'app_logo' => $nouveauLogo,
                'abonnement_moyens_paiement_ids' => $validGlobalIds,
            ],
            'anciennes_valeurs' => [
                'app_nom' => $ancien,
                'app_logo' => $ancienLogo,
                'abonnement_moyens_paiement_ids' => $anciensMoyens,
            ],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "La configuration de l'application a été mise à jour.");
    }

    public function parametres(string $section = 'overview')
    {
        $perm = match ($section) {
            'penalites' => 'gerer_penalites_config_plateforme',
            'statuts-membres' => 'gerer_statuts_membres_plateforme',
            'statuts-utilisateurs' => 'gerer_statuts_utilisateurs_plateforme',
            'periodicites' => 'gerer_periodicites_plateforme',
            default => 'gerer_parametres_plateforme',
        };
        $this->checkPlatformAccess($perm);

        $roles = Role::withoutGlobalScopes()->whereNull('association_id')->with('permissions')->get();
        $permissions = Permission::withoutGlobalScopes()->whereNull('association_id')->get();
        $statutsMembres = StatutMembre::withoutGlobalScopes()->whereNull('association_id')->get();
        $statutsUsers = StatutUser::withoutGlobalScopes()->whereNull('association_id')->get();
        $periodicites = Periodicite::withoutGlobalScopes()->whereNull('association_id')->get();
        $devises = Devise::withoutGlobalScopes()->whereNull('association_id')->get();
        $parametresPenalites = ParametrePenalite::withoutGlobalScopes()
            ->whereNull('association_id')
            ->orderBy('categorie')
            ->orderBy('code')
            ->get();

        return Inertia::render('SuperAdmin/Parametres/Index', [
            'roles' => $roles,
            'permissions' => $permissions,
            'statutsMembres' => $statutsMembres,
            'statutsUsers' => $statutsUsers,
            'periodicites' => $periodicites,
            'devises' => $devises,
            'parametresPenalites' => $parametresPenalites,
            'activeSection' => $section,
        ]);
    }

    /**
     * Active / désactive un statut membre global.
     */
    public function storeStatutMembreGlobal(Request $request)
    {
        $this->checkPlatformAccess('gerer_statuts_membres_plateforme');
        $request->merge(['code_statut' => strtolower(trim((string) $request->input('code_statut')))]);

        $validated = $request->validate([
            'code_statut' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/'],
            'description_statut' => 'required|string|max:255',
        ]);

        if (StatutMembre::withoutGlobalScopes()->whereNull('association_id')
            ->where('code_statut', $validated['code_statut'])->exists()
        ) {
            return back()->withErrors(['code_statut' => 'Ce code de statut membre existe déjà.'])->withInput();
        }

        $statut = StatutMembre::withoutEvents(fn () => StatutMembre::create([
            'association_id' => null,
            'code_statut' => $validated['code_statut'],
            'description_statut' => $validated['description_statut'],
            'est_defaut' => true,
            'actif' => true,
        ]));
        $this->journaliser('creation_statut_membre_global', $statut->id, $statut->only([
            'code_statut', 'description_statut', 'actif',
        ]), 'StatutMembre');

        return back()->with('success', 'Statut membre global créé.');
    }

    public function updateStatutMembreGlobal(Request $request, int $statut)
    {
        $this->checkPlatformAccess('gerer_statuts_membres_plateforme');
        $modele = StatutMembre::withoutGlobalScopes()->whereNull('association_id')->findOrFail($statut);
        $validated = $request->validate([
            'description_statut' => 'required|string|max:255',
        ]);

        $modele->update($validated);
        $this->journaliser('modification_statut_membre_global', $modele->id, [
            'code_statut' => $modele->code_statut,
            'description_statut' => $modele->description_statut,
        ], 'StatutMembre');

        return back()->with('success', 'Statut membre global mis à jour.');
    }

    public function storeStatutUserGlobal(Request $request)
    {
        $this->checkPlatformAccess('gerer_statuts_utilisateurs_plateforme');
        $request->merge(['code_statut' => strtolower(trim((string) $request->input('code_statut')))]);

        $validated = $request->validate([
            'code_statut' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/'],
            'description_statut' => 'required|string|max:255',
        ]);

        if (StatutUser::withoutGlobalScopes()->whereNull('association_id')
            ->where('code_statut', $validated['code_statut'])->exists()
        ) {
            return back()->withErrors(['code_statut' => 'Ce code de statut utilisateur existe déjà.'])->withInput();
        }

        $statut = StatutUser::withoutEvents(fn () => StatutUser::create([
            'association_id' => null,
            'code_statut' => $validated['code_statut'],
            'description_statut' => $validated['description_statut'],
            'est_defaut' => true,
            'actif' => true,
        ]));
        $this->journaliser('creation_statut_utilisateur_global', $statut->id, $statut->only([
            'code_statut', 'description_statut', 'actif',
        ]), 'StatutUser');

        return back()->with('success', 'Statut utilisateur global créé.');
    }

    public function updateStatutUserGlobal(Request $request, int $statut)
    {
        $this->checkPlatformAccess('gerer_statuts_utilisateurs_plateforme');
        $modele = StatutUser::withoutGlobalScopes()->whereNull('association_id')->findOrFail($statut);
        $validated = $request->validate([
            'description_statut' => 'required|string|max:255',
        ]);

        $modele->update($validated);
        $this->journaliser('modification_statut_utilisateur_global', $modele->id, [
            'code_statut' => $modele->code_statut,
            'description_statut' => $modele->description_statut,
        ], 'StatutUser');

        return back()->with('success', 'Statut utilisateur global mis à jour.');
    }

    public function toggleStatutMembreGlobal($statut)
    {
        $this->checkPlatformAccess('gerer_statuts_membres_plateforme');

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
        $this->checkPlatformAccess('gerer_statuts_utilisateurs_plateforme');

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
    public function storePeriodiciteGlobal(Request $request)
    {
        $this->checkPlatformAccess('gerer_periodicites_plateforme');
        $request->merge(['code_periodicite' => strtolower(trim((string) $request->input('code_periodicite')))]);

        $validated = $request->validate([
            'code_periodicite' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9_-]+$/'],
            'description' => 'required|string|max:255',
            'duree_jours' => 'required|integer|min:1',
            'duree_mois' => 'nullable|integer|min:0',
        ]);

        if (Periodicite::withoutGlobalScopes()->whereNull('association_id')
            ->where('code_periodicite', $validated['code_periodicite'])->exists()
        ) {
            return back()->withErrors(['code_periodicite' => 'Ce code de périodicité existe déjà.'])->withInput();
        }

        $periodicite = Periodicite::withoutEvents(fn () => Periodicite::create([
            'association_id' => null,
            'code_periodicite' => $validated['code_periodicite'],
            'description' => $validated['description'],
            'duree_jours' => $validated['duree_jours'],
            'duree_mois' => $validated['duree_mois'] ?? 0,
            'est_defaut' => true,
            'actif' => true,
        ]));
        $this->journaliser('creation_periodicite_globale', $periodicite->id, $periodicite->only([
            'code_periodicite', 'description', 'duree_jours', 'duree_mois', 'actif',
        ]), 'Periodicite');

        return back()->with('success', 'Périodicité globale créée.');
    }

    public function updatePeriodiciteGlobal(Request $request, int $periodicite)
    {
        $this->checkPlatformAccess('gerer_periodicites_plateforme');
        $modele = Periodicite::withoutGlobalScopes()->whereNull('association_id')->findOrFail($periodicite);
        $validated = $request->validate([
            'description' => 'required|string|max:255',
            'duree_jours' => 'required|integer|min:1',
            'duree_mois' => 'nullable|integer|min:0',
        ]);

        $modele->update([
            'description' => $validated['description'],
            'duree_jours' => $validated['duree_jours'],
            'duree_mois' => $validated['duree_mois'] ?? 0,
        ]);
        $this->journaliser('modification_periodicite_globale', $modele->id, $modele->only([
            'code_periodicite', 'description', 'duree_jours', 'duree_mois',
        ]), 'Periodicite');

        return back()->with('success', 'Périodicité globale mise à jour.');
    }

    public function togglePeriodiciteGlobal($periodicite)
    {
        $this->checkPlatformAccess('gerer_periodicites_plateforme');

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
    public function storeParametrePenaliteGlobal(Request $request)
    {
        $this->checkPlatformAccess('gerer_penalites_config_plateforme');
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $validated = $request->validate([
            'categorie' => ['required', Rule::in(['action', 'condition', 'mode'])],
            'code' => ['required', 'string', 'max:80', 'regex:/^[A-Z0-9_]+$/'],
            'nom' => 'required|string|max:150',
            'description' => 'nullable|string|max:2000',
            'unite_valeur' => 'nullable|string|max:20',
            'autorise_automatique' => 'sometimes|boolean',
            'autorise_manuelle' => 'sometimes|boolean',
        ]);

        if (ParametrePenalite::withoutGlobalScopes()->whereNull('association_id')
            ->where('categorie', $validated['categorie'])
            ->where('code', $validated['code'])
            ->exists()
        ) {
            return back()->withErrors(['code' => 'Ce code existe déjà dans cette catégorie du catalogue global.'])->withInput();
        }

        $parametre = ParametrePenalite::create([
            'association_id' => null,
            'categorie' => $validated['categorie'],
            'code' => $validated['code'],
            'nom' => $validated['nom'],
            'description' => $validated['description'] ?? null,
            'unite_valeur' => $validated['unite_valeur'] ?? null,
            'autorise_automatique' => $request->boolean('autorise_automatique'),
            'autorise_manuelle' => $request->boolean('autorise_manuelle', true),
            'actif' => true,
        ]);
        $this->journaliser('creation_parametre_penalite_global', $parametre->id, $parametre->toArray(), 'ParametrePenalite');

        return back()->with('success', 'Paramètre de pénalité global créé.');
    }

    public function updateParametrePenaliteGlobal(Request $request, int $parametre)
    {
        $this->checkPlatformAccess('gerer_penalites_config_plateforme');
        $modele = ParametrePenalite::withoutGlobalScopes()->whereNull('association_id')->findOrFail($parametre);
        $validated = $request->validate([
            'nom' => 'required|string|max:150',
            'description' => 'nullable|string|max:2000',
            'unite_valeur' => 'nullable|string|max:20',
            'autorise_automatique' => 'required|boolean',
            'autorise_manuelle' => 'required|boolean',
        ]);

        $modele->update($validated);
        $this->journaliser('modification_parametre_penalite_global', $modele->id, [
            'categorie' => $modele->categorie,
            'code' => $modele->code,
            ...$validated,
        ], 'ParametrePenalite');

        return back()->with('success', 'Paramètre de pénalité global mis à jour.');
    }

    public function toggleParametrePenaliteGlobal(int $parametre)
    {
        $this->checkPlatformAccess('gerer_penalites_config_plateforme');
        $modele = ParametrePenalite::withoutGlobalScopes()->whereNull('association_id')->findOrFail($parametre);
        $modele->update(['actif' => ! $modele->actif]);

        $this->journaliser(
            $modele->actif ? 'activation_parametre_penalite_global' : 'desactivation_parametre_penalite_global',
            $modele->id,
            ['categorie' => $modele->categorie, 'code' => $modele->code, 'actif' => $modele->actif],
            'ParametrePenalite'
        );

        return back()->with('success', $modele->actif
            ? 'Paramètre de pénalité global activé.'
            : 'Paramètre de pénalité global désactivé.');
    }

    public function roles()
    {
        $this->checkPlatformAccess('gerer_roles_plateforme');

        $roles = Role::ordonnerParPrioriteAssociation(
            Role::withoutGlobalScopes()
                ->whereNull('association_id')
                ->whereNull('deleted_at')
                ->with(['permissions' => fn ($q) => $q->withoutGlobalScopes()])
        )->get();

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
        $this->checkPlatformAccess('gerer_roles_plateforme');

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

        $this->assertNoSelfOrPlatformPrivilegeEscalation(null, $validated['nom'], $validated['permission_ids'] ?? []);

        $role = Role::withoutEvents(fn () => Role::create([
            'association_id' => null,
            'nom' => strtolower(trim($validated['nom'])),
            'description' => $validated['description'] ?? null,
            'statut' => true,
            'est_defaut' => false,
        ]));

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
        $this->checkPlatformAccess('gerer_roles_plateforme');

        if ($role->association_id !== null) {
            abort(403, 'Ce rôle appartient à une association.');
        }
        $this->assertNoSelfOrPlatformPrivilegeEscalation($role);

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

        $this->assertNoSelfOrPlatformPrivilegeEscalation($role, $validated['nom'], $validated['permission_ids']);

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
        $this->checkPlatformAccess('gerer_roles_plateforme');

        if ($role->association_id !== null) {
            abort(403, 'Ce rôle appartient à une association.');
        }
        $this->assertNoSelfOrPlatformPrivilegeEscalation($role);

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
        $this->checkPlatformAccess('gerer_roles_plateforme');

        if ($role->association_id !== null) {
            abort(403, 'Ce rôle appartient à une association.');
        }
        $this->assertNoSelfOrPlatformPrivilegeEscalation($role);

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

        $allCompanyUsers = Users::withTrashed()
            ->whereNull('association_id')
            ->with([
                'statutModel' => fn ($q) => $q->withoutGlobalScopes(),
                'roleModel' => fn ($q) => $q->withoutGlobalScopes(),
            ])
            ->orderByDesc('id')
            ->get();

        $userIds = $allCompanyUsers->pluck('id')->all();
        $overridesByUser = UserPermission::withoutGlobalScopes()
            ->whereIn('user_id', $userIds)
            ->whereNull('association_id')
            ->get()
            ->groupBy('user_id');

        $mapUser = function (Users $user) use ($overridesByUser) {
            $overrides = ($overridesByUser->get($user->id) ?? collect())
                ->keyBy('permission_id')
                ->map(fn ($ov) => [
                    'autorise' => (bool) $ov->autorise,
                    'locked_by_superadmin' => (bool) $ov->locked_by_superadmin,
                ]);

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_super_admin' => (bool) $user->is_super_admin,
                'role' => $user->roleModel?->nom ?? $user->role,
                'statut_id' => $user->statut_id,
                'statut_nom' => $user->statutModel
                    ? ($user->statutModel->description_statut ?: $user->statutModel->code_statut)
                    : 'Actif',
                'actif' => AccountStatus::isUserAllowed($user),
                'supprime' => $user->trashed(),
                'created_at' => $user->created_at,
                'last_login_at' => $user->last_login_at,
                'user_perms' => $overrides,
            ];
        };

        $superAdmins = $allCompanyUsers->filter(fn (Users $u) => (bool) $u->is_super_admin)->map($mapUser)->values();
        $platformAdmins = $allCompanyUsers->filter(fn (Users $u) => ! $u->is_super_admin)->map($mapUser)->values();

        $statuts = StatutUser::withoutGlobalScopes()
            ->whereNull('association_id')
            ->orderBy('id')
            ->get();

        $platformPermissions = $this->platformPermissionsCatalogue();

        return Inertia::render('SuperAdmin/SuperAdmins/Index', [
            'superAdmins' => $superAdmins,
            'platformAdmins' => $platformAdmins,
            'platformPermissions' => $platformPermissions,
            'statuts' => $statuts,
        ]);
    }

    /**
     * Page dédiée à la gestion des Administrateurs Plateforme (délégation de permissions).
     */
    public function platformAdmins()
    {
        $this->checkPlatformAccess(...self::PLATFORM_ADMIN_MANAGEMENT_PERMISSIONS);

        $platformUsers = Users::withTrashed()
            ->whereNull('association_id')
            ->where('is_super_admin', false)
            ->with([
                'statutModel' => fn ($q) => $q->withoutGlobalScopes(),
                'roleModel' => fn ($q) => $q->withoutGlobalScopes(),
            ])
            ->orderByDesc('id')
            ->get();

        $userIds = $platformUsers->pluck('id')->all();
        $overridesByUser = UserPermission::withoutGlobalScopes()
            ->whereIn('user_id', $userIds)
            ->whereNull('association_id')
            ->get()
            ->groupBy('user_id');

        $platformAdmins = $platformUsers->map(function (Users $user) use ($overridesByUser) {
            $overrides = ($overridesByUser->get($user->id) ?? collect())
                ->keyBy('permission_id')
                ->map(fn ($ov) => [
                    'autorise' => (bool) $ov->autorise,
                    'locked_by_superadmin' => (bool) $ov->locked_by_superadmin,
                ]);

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_super_admin' => false,
                'role' => $user->roleModel?->nom ?? $user->role,
                'statut_id' => $user->statut_id,
                'statut_nom' => $user->statutModel
                    ? ($user->statutModel->description_statut ?: $user->statutModel->code_statut)
                    : 'Actif',
                'actif' => AccountStatus::isUserAllowed($user),
                'supprime' => $user->trashed(),
                'created_at' => $user->created_at,
                'last_login_at' => $user->last_login_at,
                'user_perms' => $overrides,
            ];
        })->values();

        $statuts = StatutUser::withoutGlobalScopes()
            ->whereNull('association_id')
            ->orderBy('id')
            ->get();

        $platformPermissions = $this->platformPermissionsCatalogue();

        return Inertia::render('SuperAdmin/PlatformAdmins/Index', [
            'platformAdmins' => $platformAdmins,
            'platformPermissions' => $platformPermissions,
            'rolePermissionIds' => $this->inheritablePlatformRolePermissionIds(),
            'statuts' => $statuts,
            'managementPermissions' => $this->platformAdminManagementFlags(),
        ]);
    }

    public function storePlatformAdmin(Request $request, TemporaryPasswordService $temporaryPasswords)
    {
        $this->checkPlatformAccess('creer_administrateur_plateforme');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')->whereNull('deleted_at'),
            ],
            'permission_ids' => 'nullable|array',
            'permission_ids.*' => 'integer|exists:permissions,id',
        ], [
            'email.unique' => 'Cette adresse email est déjà utilisée.',
        ]);

        $isSuperAdmin = (bool) Auth::user()?->isSuperAdmin();
        $selectedIds = collect($validated['permission_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
        if (! $isSuperAdmin && $selectedIds->isNotEmpty()) {
            if (! Auth::user()->hasPermission('gerer_permissions_administrateur_plateforme')) {
                abort(403, 'La permission de gestion des permissions est requise pour attribuer des permissions initiales.');
            }

            $catalogueIds = Permission::withoutGlobalScopes()
                ->whereNull('association_id')
                ->where('nom', 'like', '%_plateforme')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            if ($selectedIds->diff($catalogueIds)->isNotEmpty()) {
                abort(403, 'Seules les permissions de niveau plateforme peuvent être attribuées à la création par un administrateur délégué.');
            }
        }

        $platformRole = Role::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('nom', 'platform_admin')
            ->whereNull('deleted_at')
            ->first();

        $statutActif = $this->statutGlobalParCode('actif');

        $user = Users::create([
            'association_id' => null,
            'is_super_admin' => false,
            'role_id' => $platformRole?->id,
            'statut_id' => $statutActif?->id,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Str::password(24, letters: true, numbers: true, symbols: true, spaces: false),
            'role' => 'platform_admin',
            'force_password_change' => true,
            'mfa_enabled' => true,
        ]);

        $roleInheritedIds = collect($this->inheritablePlatformRolePermissionIds());
        $validGlobalIds = Permission::withoutGlobalScopes()
            ->whereNull('association_id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id);

        // Option B à la création :
        // - Les permissions héritables sélectionnées restent héritées du rôle (pas de ligne inutile).
        // - Les permissions héritables NON sélectionnées sont enregistrées en refus individuel (autorise = false).
        // - Les permissions non héritables sélectionnées (si autorisé) sont enregistrées en accord individuel (autorise = true).
        $toGrant = $selectedIds->intersect($validGlobalIds)->diff($roleInheritedIds);
        $toDeny = $roleInheritedIds->intersect($validGlobalIds)->diff($selectedIds);

        foreach ($toGrant as $permId) {
            UserPermission::updateOrCreate(
                ['user_id' => $user->id, 'permission_id' => $permId],
                [
                    'association_id' => null,
                    'autorise' => true,
                    'locked_by_superadmin' => $isSuperAdmin,
                ]
            );
        }

        foreach ($toDeny as $permId) {
            UserPermission::updateOrCreate(
                ['user_id' => $user->id, 'permission_id' => $permId],
                [
                    'association_id' => null,
                    'autorise' => false,
                    'locked_by_superadmin' => $isSuperAdmin,
                ]
            );
        }

        $temporaryPasswords->issue($user);

        $this->journaliser('creation_platform_admin', $user->id, [
            'email' => $user->email,
            'permission_ids' => $selectedIds->all(),
        ]);

        return back()->with('success', 'Administrateur plateforme créé avec succès.');
    }

    public function updatePlatformAdmin(Request $request, $user)
    {
        $this->checkPlatformAccess('modifier_administrateur_plateforme');

        $cible = $this->platformAdminCible($user);
        if ($cible->trashed()) {
            return back()->with('error', 'Ce compte est supprimé. Restaurez-le avant de le modifier.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')->whereNull('deleted_at')->ignore($cible->id),
            ],
        ], [
            'email.unique' => 'Cette adresse email est déjà utilisée.',
        ]);

        $cible->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
        ]);

        $this->journaliser('modification_platform_admin', $cible->id, [
            'name' => $cible->name,
            'email' => $cible->email,
        ]);

        return back()->with('success', 'Administrateur plateforme mis à jour.');
    }

    public function togglePlatformAdmin($user)
    {
        $this->checkPlatformAccess('activer_desactiver_administrateur_plateforme');

        $cible = $this->platformAdminCible($user);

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
            $actif ? 'desactivation_platform_admin' : 'activation_platform_admin',
            $cible->id,
            ['email' => $cible->email, 'statut' => $code]
        );

        return back()->with('success', $actif
            ? 'Administrateur plateforme désactivé.'
            : 'Administrateur plateforme activé.');
    }

    public function destroyPlatformAdmin($user)
    {
        $this->checkPlatformAccess('activer_desactiver_administrateur_plateforme');

        $cible = $this->platformAdminCible($user);

        if ($cible->id === Auth::id()) {
            return back()->with('error', 'Vous ne pouvez pas supprimer votre propre compte.');
        }

        if ($cible->trashed()) {
            return back()->with('error', 'Ce compte est déjà supprimé.');
        }

        $cible->delete();

        $this->journaliser('suppression_platform_admin', $cible->id, ['email' => $cible->email]);

        return back()->with('success', 'Administrateur plateforme supprimé (suppression logique).');
    }

    public function restorePlatformAdmin($user)
    {
        $this->checkPlatformAccess('activer_desactiver_administrateur_plateforme');

        $cible = $this->platformAdminCible($user);

        if (! $cible->trashed()) {
            return back()->with('info', 'Ce compte est déjà actif.');
        }

        $cible->restore();

        $statutActif = $this->statutGlobalParCode('actif');
        if ($statutActif) {
            $cible->update(['statut_id' => $statutActif->id]);
        }

        $this->journaliser('restauration_platform_admin', $cible->id, ['email' => $cible->email]);

        return back()->with('success', 'Administrateur plateforme restauré.');
    }

    public function updatePlatformAdminPermission(Request $request, $user)
    {
        $this->checkPlatformAccess('gerer_permissions_administrateur_plateforme');

        $cible = $this->platformAdminCible($user);
        $this->assertPlatformAdminPermissionsEditable($cible);

        $validated = $request->validate([
            'permission_id' => 'required|integer|exists:permissions,id',
            'autorise' => 'required|boolean',
        ]);

        $permission = Permission::withoutGlobalScopes()
            ->whereNull('association_id')
            ->findOrFail((int) $validated['permission_id']);

        $this->assertPlatformPermissionNotLocked($cible, [$permission->id]);

        UserPermission::updateOrCreate(
            ['user_id' => $cible->id, 'permission_id' => $permission->id],
            [
                'association_id' => null,
                'autorise' => (bool) $validated['autorise'],
                'locked_by_superadmin' => (bool) Auth::user()?->isSuperAdmin(),
            ]
        );

        $this->journaliser('modification_permission_platform_admin', $cible->id, [
            'email' => $cible->email,
            'permission' => $permission->nom,
            'autorise' => (bool) $validated['autorise'],
        ]);

        return back()->with('success', 'Permission de l’administrateur plateforme mise à jour.');
    }

    /**
     * Page dédiée aux permissions d'un Administrateur plateforme : groupes,
     * état accordé/refusé et attribution de nouvelles permissions.
     */
    public function platformAdminPermissions(Request $request, $user)
    {
        $this->checkPlatformAccess(...self::PLATFORM_ADMIN_MANAGEMENT_PERMISSIONS);

        $cible = $this->platformAdminCible($user);
        $flags = $this->platformAdminManagementFlags();
        $overrides = UserPermission::withoutGlobalScopes()
            ->where('user_id', $cible->id)
            ->whereNull('association_id')
            ->get()
            ->keyBy('permission_id')
            ->map(fn ($ov) => [
                'autorise' => (bool) $ov->autorise,
                'locked_by_superadmin' => (bool) $ov->locked_by_superadmin,
            ]);

        $rolePermissionIds = $this->inheritablePlatformRolePermissionIds();

        return Inertia::render('SuperAdmin/PlatformAdmins/Permissions', [
            'platformAdmin' => [
                'id' => $cible->id,
                'name' => $cible->name,
                'email' => $cible->email,
                'actif' => AccountStatus::isUserAllowed($cible),
                'supprime' => $cible->trashed(),
                'user_perms' => $overrides,
            ],
            'platformPermissions' => $this->platformPermissionsCatalogue(),
            'rolePermissionIds' => $rolePermissionIds,
            'nonInheritablePermissions' => Users::NON_INHERITABLE_PLATFORM_PERMISSIONS,
            'canEdit' => $flags['can_manage_permissions']
                && ! $cible->trashed()
                && ! $this->isSelfTargetForNonSuperAdmin($cible),
            'canManagePermissions' => $flags['can_manage_permissions'],
            'isSuperAdmin' => (bool) Auth::user()?->isSuperAdmin(),
        ]);
    }

    /**
     * Accorde ou refuse un ensemble de permissions globales en une seule action.
     *
     * @param  list<int|string>  $permissionIds
     */
    public function updatePlatformAdminPermissionsBulk(Request $request, $user)
    {
        $this->checkPlatformAccess('gerer_permissions_administrateur_plateforme');

        $cible = $this->platformAdminCible($user);
        $this->assertPlatformAdminPermissionsEditable($cible);

        $validated = $request->validate([
            'permission_ids' => 'required|array|min:1',
            'permission_ids.*' => 'integer|exists:permissions,id',
            'autorise' => 'required|boolean',
        ]);

        $validIds = Permission::withoutGlobalScopes()
            ->whereNull('association_id')
            ->whereIn('id', $validated['permission_ids'])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $this->assertPlatformPermissionNotLocked($cible, $validIds);

        $isSuperAdmin = (bool) Auth::user()?->isSuperAdmin();
        foreach ($validIds as $permissionId) {
            UserPermission::updateOrCreate(
                ['user_id' => $cible->id, 'permission_id' => $permissionId],
                [
                    'association_id' => null,
                    'autorise' => (bool) $validated['autorise'],
                    'locked_by_superadmin' => $isSuperAdmin,
                ]
            );
        }

        $this->journaliser('modification_permission_platform_admin_groupe', $cible->id, [
            'email' => $cible->email,
            'permission_ids' => $validIds,
            'autorise' => (bool) $validated['autorise'],
        ]);

        return back()->with('success', count($validIds).' permission(s) mise(s) à jour.');
    }

    /**
     * Réinitialise une ou plusieurs permissions individuelles d'un Administrateur
     * plateforme afin qu'elles reviennent à la valeur héritée du rôle platform_admin.
     */
    public function resetPlatformAdminPermission(Request $request, $user)
    {
        $this->checkPlatformAccess('gerer_permissions_administrateur_plateforme');

        $cible = $this->platformAdminCible($user);
        $this->assertPlatformAdminPermissionsEditable($cible);

        $validated = $request->validate([
            'permission_id' => 'nullable|integer|exists:permissions,id',
            'permission_ids' => 'nullable|array',
            'permission_ids.*' => 'integer|exists:permissions,id',
        ]);

        $requestedIds = collect($validated['permission_ids'] ?? []);
        if (! empty($validated['permission_id'])) {
            $requestedIds->push((int) $validated['permission_id']);
        }
        $requestedIds = $requestedIds->map(fn ($id) => (int) $id)->unique()->values();

        if ($requestedIds->isEmpty()) {
            return back()->with('error', 'Aucune permission sélectionnée.');
        }

        $validIds = Permission::withoutGlobalScopes()
            ->whereNull('association_id')
            ->whereIn('id', $requestedIds->all())
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $this->assertPlatformPermissionNotLocked($cible, $validIds);

        UserPermission::withoutGlobalScopes()
            ->where('user_id', $cible->id)
            ->whereNull('association_id')
            ->whereIn('permission_id', $validIds)
            ->delete();

        $this->journaliser('reinitialisation_permission_platform_admin', $cible->id, [
            'email' => $cible->email,
            'permission_ids' => $validIds,
        ]);

        return back()->with('success', count($validIds).' permission(s) réinitialisée(s) à la valeur du rôle.');
    }

    /**
     * IDs des permissions *_plateforme effectivement héritables depuis le rôle
     * global platform_admin (hors permissions sensibles réservées à la délégation
     * explicite via user_permissions).
     *
     * @return list<int>
     */
    private function inheritablePlatformRolePermissionIds(): array
    {
        $roleId = Role::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('nom', 'platform_admin')
            ->where('statut', true)
            ->whereNull('deleted_at')
            ->value('id');

        if (! $roleId) {
            return [];
        }

        return Permission::withoutGlobalScopes()
            ->whereNull('association_id')
            ->whereNotIn('nom', Users::NON_INHERITABLE_PLATFORM_PERMISSIONS)
            ->whereHas('roles', fn ($q) => $q->withoutGlobalScopes()->whereKey($roleId))
            ->pluck('permissions.id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /** @return array{can_create: bool, can_edit: bool, can_toggle: bool, can_manage_permissions: bool} */
    private function platformAdminManagementFlags(): array
    {
        $user = Auth::user();
        $isSuperAdmin = (bool) $user?->isSuperAdmin();

        return [
            'can_create' => $isSuperAdmin || (bool) $user?->hasPermission('creer_administrateur_plateforme'),
            'can_edit' => $isSuperAdmin || (bool) $user?->hasPermission('modifier_administrateur_plateforme'),
            'can_toggle' => $isSuperAdmin || (bool) $user?->hasPermission('activer_desactiver_administrateur_plateforme'),
            'can_manage_permissions' => $isSuperAdmin || (bool) $user?->hasPermission('gerer_permissions_administrateur_plateforme'),
        ];
    }

    /**
     * Un Administrateur plateforme délégué (non Super Admin) ne peut pas modifier
     * ses propres permissions, afin d'empêcher toute auto-élévation de privilèges.
     */
    private function isSelfTargetForNonSuperAdmin(Users $cible): bool
    {
        $actor = Auth::user();

        return (bool) ($actor && ! $actor->isSuperAdmin() && (int) $cible->id === (int) $actor->id);
    }

    private function assertPlatformAdminPermissionsEditable(Users $cible): void
    {
        if ($cible->trashed() || $this->isSelfTargetForNonSuperAdmin($cible)) {
            abort(403, 'Vous ne pouvez pas modifier les permissions de ce compte.');
        }
    }

    /**
     * Les permissions individuellement verrouillées par le Super Administrateur
     * restent intouchables pour un administrateur délégué.
     *
     * @param  list<int>  $permissionIds
     */
    private function assertPlatformPermissionNotLocked(Users $cible, array $permissionIds): void
    {
        $actor = Auth::user();
        if (! $actor || $actor->isSuperAdmin() || empty($permissionIds)) {
            return;
        }

        $hasLockedOverride = UserPermission::withoutGlobalScopes()
            ->where('user_id', $cible->id)
            ->whereNull('association_id')
            ->whereIn('permission_id', $permissionIds)
            ->where('locked_by_superadmin', true)
            ->exists();

        if ($hasLockedOverride) {
            abort(403, 'Ce droit est verrouillé par le Super Administrateur ; seule sa modification par le Super Administrateur est autorisée.');
        }
    }

    /**
     * Catalogue complet des permissions globales attribuables/retirables
     * à un Administrateur Plateforme (identique aux permissions affichées
     * sur la fiche du rôle platform_admin dans « Rôles utilisateurs »).
     *
     * @return Collection<int, Permission>
     */
    private function platformPermissionsCatalogue()
    {
        return Permission::withoutGlobalScopes()
            ->whereNull('association_id')
            ->orderBy('nom')
            ->get(['id', 'nom', 'description', 'groupe']);
    }

    private function platformAdminCible($user): Users
    {
        return Users::withTrashed()
            ->whereNull('association_id')
            ->where('is_super_admin', false)
            ->findOrFail($user);
    }

    public function storeSuperAdmin(Request $request, TemporaryPasswordService $temporaryPasswords)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('users', 'email')->whereNull('deleted_at'),
            ],
        ], [
            'email.unique' => 'Cette adresse email est déjà utilisée.',
        ]);

        $statutActif = $this->statutGlobalParCode('actif');

        $user = Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'role_id' => null,
            'statut_id' => $statutActif?->id,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Str::password(24, letters: true, numbers: true, symbols: true, spaces: false),
            'role' => 'super_admin',
            'force_password_change' => true,
            'mfa_enabled' => true,
        ]);
        $temporaryPasswords->issue($user);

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
        ], [
            'email.unique' => 'Cette adresse email est déjà utilisée.',
        ]);

        $donnees = [
            'name' => $validated['name'],
            'email' => $validated['email'],
        ];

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
        $this->checkPlatformAccess('consulter_audit_plateforme');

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
     * Gérer les types de pièces d'identité globaux au niveau Super Admin.
     */
    public function typesPieces()
    {
        $this->checkPlatformAccess('gerer_types_pieces_plateforme');

        $pieces = TypePieceIdentite::withoutGlobalScopes()
            ->whereNull('association_id')
            ->orderBy('id', 'asc')
            ->get();

        return Inertia::render('SuperAdmin/TypesPieces/Index', [
            'pieces' => $pieces,
        ]);
    }

    public function storeTypePiece(Request $request)
    {
        $this->checkPlatformAccess('gerer_types_pieces_plateforme');

        $validated = $request->validate([
            'code_piece' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/'],
            'nom_piece' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
        ]);

        $codePiece = strtoupper(trim($validated['code_piece']));
        if (TypePieceIdentite::withoutGlobalScopes()->whereNull('association_id')->where('code_piece', $codePiece)->exists()) {
            return back()->withErrors(['code_piece' => 'Ce code de pièce existe déjà dans le référentiel global.'])->withInput();
        }

        $piece = TypePieceIdentite::withoutEvents(fn () => TypePieceIdentite::create([
            'association_id' => null, // Pièce globale prédéfinie
            'code_piece' => $codePiece,
            'nom_piece' => $validated['nom_piece'],
            'description' => $validated['description'] ?? null,
            'statut' => true,
        ]));

        $this->journaliser('creation_type_piece_global', $piece->id, [
            'code_piece' => $piece->code_piece,
            'nom_piece' => $piece->nom_piece,
        ], 'TypePieceIdentite');

        return back()->with('success', 'Nouveau type de pièce de base enregistré.');
    }

    public function updateTypePiece(Request $request, $id)
    {
        $this->checkPlatformAccess('gerer_types_pieces_plateforme');

        $piece = TypePieceIdentite::withoutGlobalScopes()->findOrFail($id);

        $validated = $request->validate([
            'nom_piece' => 'sometimes|required|string|max:100',
            'description' => 'nullable|string|max:255',
            'statut' => 'sometimes|required|boolean',
        ]);

        if ($piece->association_id !== null
            && (array_key_exists('nom_piece', $validated) || array_key_exists('description', $validated))
        ) {
            abort(403, 'Seuls les types de pièces globaux peuvent être modifiés.');
        }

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
        $this->checkPlatformAccess('gerer_moyens_paiement_plateforme');

        $moyens = MoyenPaiement::where(function ($q) {
            $q->where('est_global', true)
                ->orWhere('plateforme_seulement', true)
                ->orWhereNull('association_id');
        })
            ->orderBy('plateforme_seulement')
            ->orderBy('nom_paiement')
            ->get();

        return Inertia::render('SuperAdmin/MoyensPaiement/Index', [
            'moyens' => $moyens,
        ]);
    }

    public function storeMoyenPaiement(Request $request)
    {
        $this->checkPlatformAccess('gerer_moyens_paiement_plateforme');

        $validated = $request->validate([
            'code_paiement' => 'required|string|max:80|unique:moyens_paiement,code_paiement',
            'nom_paiement' => 'required|string|max:120',
            'description' => 'nullable|string',
            'type_paiement' => 'required|in:en_ligne,manuel',
            'fournisseur' => 'required|in:cinetpay,manuel',
            'statut' => 'nullable|in:actif,inactif',
            'plateforme_seulement' => 'nullable|boolean',
        ]);

        $plateformeSeulement = (bool) ($validated['plateforme_seulement'] ?? false);

        $moyen = MoyenPaiement::create([
            'association_id' => null,
            'code_paiement' => strtoupper(trim($validated['code_paiement'])),
            'nom_paiement' => $validated['nom_paiement'],
            'description' => $validated['description'] ?? null,
            'type_paiement' => $validated['type_paiement'],
            'fournisseur' => $validated['fournisseur'],
            'est_global' => ! $plateformeSeulement,
            'plateforme_seulement' => $plateformeSeulement,
            'statut' => $validated['statut'] ?? 'actif',
        ]);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => $plateformeSeulement ? 'creation_moyen_paiement_plateforme' : 'creation_moyen_paiement_global',
            'model_type' => 'MoyenPaiement',
            'model_id' => $moyen->id,
            'nouvelles_valeurs' => $moyen->toArray(),
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', $plateformeSeulement
            ? 'Moyen de paiement réservé à la plateforme créé avec succès.'
            : 'Moyen de paiement global créé avec succès.');
    }

    public function updateMoyenPaiement(Request $request, MoyenPaiement $moyen)
    {
        $this->checkPlatformAccess('gerer_moyens_paiement_plateforme');

        $validated = $request->validate([
            'nom_paiement' => 'sometimes|required|string|max:120',
            'description' => 'nullable|string',
            'type_paiement' => 'sometimes|required|in:en_ligne,manuel',
            'fournisseur' => 'sometimes|required|in:cinetpay,manuel',
            'statut' => 'sometimes|required|in:actif,inactif',
            'plateforme_seulement' => 'sometimes|boolean',
        ]);

        if (array_key_exists('plateforme_seulement', $validated)) {
            $plateformeSeulement = (bool) $validated['plateforme_seulement'];
            $validated['plateforme_seulement'] = $plateformeSeulement;
            $validated['est_global'] = ! $plateformeSeulement;
        }

        $moyen->update($validated);

        $this->journaliser('modification_moyen_paiement_global', $moyen->id, [
            'nom_paiement' => $moyen->nom_paiement,
            'statut' => $moyen->statut,
            'plateforme_seulement' => (bool) $moyen->plateforme_seulement,
        ], 'MoyenPaiement');

        return back()->with('success', 'Moyen de paiement mis à jour.');
    }

    public function toggleMoyenPaiement(MoyenPaiement $moyen)
    {
        $this->checkPlatformAccess('gerer_moyens_paiement_plateforme');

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
        $this->checkPlatformAccess('gerer_devises_plateforme');

        $devises = Devise::whereNull('association_id')
            ->orderBy('code_devise')
            ->get();

        return Inertia::render('SuperAdmin/Devises/Index', [
            'devises' => $devises,
        ]);
    }

    public function storeDevise(Request $request)
    {
        $this->checkPlatformAccess('gerer_devises_plateforme');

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
        $this->checkPlatformAccess('gerer_devises_plateforme');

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
        $this->checkPlatformAccess('gerer_devises_plateforme');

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
        $this->checkPlatformAccess('gerer_abonnements_plateforme');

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
        $this->checkPlatformAccess('gerer_abonnements_plateforme');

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
        $this->checkPlatformAccess('gerer_abonnements_plateforme');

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
        $this->checkPlatformAccess('gerer_abonnements_plateforme');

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
        $this->checkPlatformAccess('gerer_souscriptions_plateforme', 'gerer_abonnements_plateforme');

        $search = trim((string) $request->input('search', ''));
        $statut = trim((string) $request->input('statut', ''));

        $query = SouscriptionAbonnement::with(['abonnement', 'cleAcces.association', 'association', 'moyenPaiement'])
            ->latest('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('nom', 'like', "%{$search}%")
                    ->orWhere('prenom', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('reference_paiement', 'like', "%{$search}%")
                    ->orWhereHas('abonnement', fn ($a) => $a->where('nom', 'like', "%{$search}%"))
                    ->orWhereHas('cleAcces', fn ($c) => $c->where('cle', 'like', "%{$search}%"))
                    ->orWhereHas('association', fn ($a) => $a->withoutGlobalScopes()->where('nom', 'like', "%{$search}%"));
            });
        }

        if (in_array($statut, ['paye', 'en_attente', 'annule', 'bloque'], true)) {
            $query->where('statut', $statut);
        }

        $souscriptions = $query->paginate(PerPage::resolve($request))->withQueryString();

        return Inertia::render('SuperAdmin/Souscriptions/Index', [
            'souscriptions' => $souscriptions,
            'filters' => [
                'search' => $search,
                'statut' => $statut,
            ],
        ]);
    }

    public function renvoyerCleSouscription(Request $request, SouscriptionAbonnement $souscription)
    {
        $this->checkPlatformAccess('gerer_abonnements_plateforme');

        $souscription->load('cleAcces');
        if (! $souscription->cleAcces) {
            return back()->with('error', 'Aucune clé associée à cette souscription.');
        }

        try {
            MailNotification::route('mail', $souscription->email)
                ->notify(new SubscriptionAccessKeyNotification($souscription->cleAcces->cle));
        } catch (\Throwable $e) {
            Log::warning("Échec du renvoi de clé pour {$souscription->email} : {$e->getMessage()}");

            return back()->with('error', "Impossible d'envoyer la clé à {$souscription->email}. Vérifiez la configuration email puis réessayez.");
        }

        Notification::create([
            'type' => 'cle_envoyee',
            'titre' => 'Clé d\'activation renvoyée',
            'message' => "La clé d'activation a été renvoyée à {$souscription->email}.",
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

        return back()->with('success', "La clé d'activation a été renvoyée à {$souscription->email}.");
    }

    public function regenererCleSouscription(Request $request, SouscriptionAbonnement $souscription)
    {
        $this->checkPlatformAccess('gerer_abonnements_plateforme');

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
            'message' => "Une nouvelle clé d'activation a été régénérée pour {$souscription->email}.",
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
            Log::warning("Échec d'envoi de la nouvelle clé pour {$souscription->email} : {$e->getMessage()}");

            return back()->with('error', "La nouvelle clé a été générée, mais son envoi à {$souscription->email} a échoué. Vérifiez la configuration email puis utilisez \"Renvoyer la clé\".");
        }

        return back()->with('success', "Une nouvelle clé d'activation a été générée et envoyée à {$souscription->email}.");
    }

    /**
     * Module « Administration Association » : sélection de l'association à administrer.
     */
    public function administrationAssociation(Request $request)
    {
        $this->checkPlatformAccess('administrer_associations_plateforme', 'gerer_associations_plateforme');

        $associations = Association::query()
            ->withCount(['members', 'cycles', 'users'])
            ->orderBy('nom')
            ->get()
            ->map(fn (Association $a) => [
                'id' => $a->id,
                'nom' => $a->nom,
                'statut' => $a->statut,
                'membres_count' => $a->members_count ?? 0,
                'cycles_count' => $a->cycles_count ?? 0,
                'users_count' => $a->users_count ?? 0,
            ]);

        $activeId = $request->session()->get('active_association_id')
            ? (int) $request->session()->get('active_association_id')
            : null;

        return Inertia::render('SuperAdmin/AdministrationAssociation/Index', [
            'associations' => $associations,
            'activeAssociationId' => $activeId,
            'isSuperAdmin' => (bool) Auth::user()?->isSuperAdmin(),
        ]);
    }

    /**
     * Définir l'association active en session pour le Super Administrateur et ouvrir son espace.
     */
    public function selectionnerAssociation(Request $request)
    {
        $this->checkPlatformAccess('administrer_associations_plateforme', 'gerer_associations_plateforme');

        $validated = $request->validate([
            'association_id' => 'required|integer|exists:associations,id',
        ], [
            'association_id.required' => 'Veuillez sélectionner une association.',
            'association_id.exists' => 'L\'association sélectionnée est introuvable.',
        ]);

        $association = Association::findOrFail((int) $validated['association_id']);

        $request->session()->put('active_association_id', $association->id);

        AuditLog::create([
            'association_id' => $association->id,
            'user_id' => Auth::id(),
            'action' => 'administration_association_entree',
            'model_type' => 'AdministrationAssociation',
            'model_id' => $association->id,
            'nouvelles_valeurs' => [
                'utilisateur_id' => Auth::id(),
                'utilisateur_nom' => Auth::user()?->name,
                'role' => Auth::user()?->isSuperAdmin() ? 'Super Administrateur' : 'Administrateur Plateforme',
                'association_id' => $association->id,
                'association_nom' => $association->nom,
                'horodatage' => now()->toIso8601String(),
            ],
            'ip_address' => $request->ip(),
        ]);

        return redirect('/dashboard')->with(
            'success',
            "Mode Administration Association activé pour {$association->nom}."
        );
    }

    /**
     * Quitter le contexte d'administration d'association et revenir à l'espace
     * d'origine (Super Admin ou Administrateur plateforme).
     */
    public function quitterAdministrationAssociation(Request $request)
    {
        $this->checkPlatformAccess('administrer_associations_plateforme', 'gerer_associations_plateforme');

        $assocId = $request->session()->get('active_association_id');
        $user = Auth::user();
        $roleLabel = $user?->isSuperAdmin() ? 'Super Administrateur' : 'Administrateur Plateforme';

        if ($assocId) {
            $association = Association::find((int) $assocId);

            AuditLog::create([
                'association_id' => (int) $assocId,
                'user_id' => Auth::id(),
                'action' => 'administration_association_sortie',
                'model_type' => 'AdministrationAssociation',
                'model_id' => (int) $assocId,
                'nouvelles_valeurs' => [
                    'utilisateur_id' => Auth::id(),
                    'utilisateur_nom' => $user?->name,
                    'role' => $roleLabel,
                    'association_id' => (int) $assocId,
                    'association_nom' => $association?->nom,
                    'horodatage' => now()->toIso8601String(),
                ],
                'ip_address' => $request->ip(),
            ]);
        }

        $request->session()->forget('active_association_id');

        return redirect('/super-admin/administration-association')
            ->with('success', "Vous avez quitté le contexte de l'association.");
    }

    public function bloquerSouscription(Request $request, SouscriptionAbonnement $souscription)
    {
        $this->checkPlatformAccess('gerer_abonnements_plateforme');
        $souscription->load('association');

        $souscription->update(['statut' => 'annule']);

        if ($souscription->association) {
            $ancien = $souscription->association->statut;
            $souscription->association->update(['statut' => 'suspendue']);
            AuditLog::create([
                'association_id' => $souscription->association_id,
                'user_id' => auth()->id(),
                'action' => 'suspension_association_souscription',
                'model_type' => 'Association',
                'model_id' => $souscription->association_id,
                'anciennes_valeurs' => ['statut' => $ancien],
                'nouvelles_valeurs' => ['statut' => 'suspendue', 'souscription_id' => $souscription->id],
                'ip_address' => $request->ip(),
            ]);
        }

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'blocage_souscription',
            'model_type' => 'SouscriptionAbonnement',
            'model_id' => $souscription->id,
            'nouvelles_valeurs' => ['statut' => 'annule', 'effet' => 'association_suspendue'],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "Souscription bloquée. L'association liée (si elle existe) est suspendue : ses utilisateurs et membres ne pourront plus se connecter.");
    }

    /**
     * Valide une souscription r\xE9gl\xE9e en main propre par le superadmin.
     */
    public function validerMainEnMain(Request $request, SouscriptionAbonnement $souscription)
    {
        $this->checkPlatformAccess('gerer_abonnements_plateforme');

        app(AbonnementController::class)
            ->finaliserMainEnMain($souscription, $request->ip());

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'validation_main_en_main',
            'model_type' => 'SouscriptionAbonnement',
            'model_id' => $souscription->id,
            'nouvelles_valeurs' => ['statut' => 'paye', 'moyen' => 'main_en_main'],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Paiement en main propre valid\xE9 : la cl\xE9 d\'activation a \xE9t\xE9 envoy\xE9e au souscripteur.');
    }

    public function reactiverSouscription(Request $request, SouscriptionAbonnement $souscription)
    {
        $this->checkPlatformAccess('gerer_abonnements_plateforme');
        $souscription->load('association');

        $souscription->update(['statut' => 'paye']);

        if ($souscription->association) {
            $ancien = $souscription->association->statut;
            $souscription->association->update(['statut' => 'en_activite']);
            AuditLog::create([
                'association_id' => $souscription->association_id,
                'user_id' => auth()->id(),
                'action' => 'reactivation_association_souscription',
                'model_type' => 'Association',
                'model_id' => $souscription->association_id,
                'anciennes_valeurs' => ['statut' => $ancien],
                'nouvelles_valeurs' => ['statut' => 'en_activite', 'souscription_id' => $souscription->id],
                'ip_address' => $request->ip(),
            ]);
        }

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'reactivation_souscription',
            'model_type' => 'SouscriptionAbonnement',
            'model_id' => $souscription->id,
            'nouvelles_valeurs' => ['statut' => 'paye'],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "Souscription réactivée. L'association liée (si elle existe) a été remise en activité.");
    }

    public function revoquerCleSouscription(Request $request, SouscriptionAbonnement $souscription)
    {
        $this->checkPlatformAccess('gerer_abonnements_plateforme');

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
