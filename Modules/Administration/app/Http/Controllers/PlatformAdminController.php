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
use Modules\Abonnement\Models\Abonnement;
use Modules\Abonnement\Models\SouscriptionAbonnement;
use Modules\Administration\Models\Notification;
use App\Notifications\SubscriptionAccessKeyNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification as MailNotification;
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
            ->with(['cotisation.tour.cycle', 'association'])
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
            'nom_paiement'  => 'required|string|max:120',
            'description'   => 'nullable|string',
            'type_paiement' => 'required|in:en_ligne,manuel',
            'fournisseur'   => 'required|in:cinetpay,manuel',
            'statut'        => 'nullable|in:actif,inactif',
        ]);

        $moyen = MoyenPaiement::create([
            'association_id' => null,
            'code_paiement'  => strtoupper(trim($validated['code_paiement'])),
            'nom_paiement'   => $validated['nom_paiement'],
            'description'    => $validated['description'] ?? null,
            'type_paiement'  => $validated['type_paiement'],
            'fournisseur'    => $validated['fournisseur'],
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
            'fournisseur'   => 'sometimes|required|in:cinetpay,manuel',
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
            'code_devise'       => 'required|string|max:10',
            'nom_devise'        => 'required|string|max:100',
            'symbole'           => 'nullable|string|max:20',
            'supporte_cinetpay' => 'boolean',
            'statut'            => 'nullable|in:actif,inactif',
        ]);

        $code = strtoupper(trim($validated['code_devise']));
        if (Devise::whereNull('association_id')->where('code_devise', $code)->exists()) {
            return back()->with('error', "La devise {$code} existe déjà dans le référentiel plateforme.");
        }

        $devise = Devise::create([
            'association_id'    => null,
            'code_devise'       => $code,
            'nom_devise'        => $validated['nom_devise'],
            'symbole'           => $validated['symbole'] ?? $code,
            'supporte_cinetpay' => $request->boolean('supporte_cinetpay', true),
            'statut'            => $validated['statut'] ?? 'actif',
            'est_defaut'        => false,
        ]);

        AuditLog::create([
            'user_id'           => auth()->id(),
            'action'            => 'creation_devise_globale',
            'model_type'        => 'Devise',
            'model_id'          => $devise->id,
            'nouvelles_valeurs' => $devise->toArray(),
            'ip_address'        => $request->ip(),
        ]);

        return back()->with('success', "Devise {$code} ajoutée au référentiel.");
    }

    public function updateDevise(Request $request, Devise $devise)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'nom_devise'        => 'required|string|max:100',
            'symbole'           => 'nullable|string|max:20',
            'supporte_cinetpay' => 'boolean',
            'statut'            => 'sometimes|in:actif,inactif',
        ]);

        $devise->update([
            'nom_devise'        => $validated['nom_devise'],
            'symbole'           => $validated['symbole'] ?? $devise->symbole,
            'supporte_cinetpay' => $request->boolean('supporte_cinetpay', $devise->supporte_cinetpay),
            'statut'            => $validated['statut'] ?? $devise->statut,
        ]);

        return back()->with('success', "Devise {$devise->code_devise} mise à jour.");
    }

    public function toggleDevise(Devise $devise)
    {
        $this->checkSuperAdmin();

        $nouveauStatut = $devise->statut === 'actif' ? 'inactif' : 'actif';
        $devise->update(['statut' => $nouveauStatut]);

        return back()->with('success', "Statut de la devise {$devise->code_devise} mis à jour.");
    }

    /**
     * Super Admin : Gestion des formules d'abonnement
     */
    public function abonnements()
    {
        $this->checkSuperAdmin();

        $abonnements = Abonnement::withCount(['souscriptions', 'associationAbonnements'])
            ->with(['souscriptions' => fn($q) => $q->with('cleAcces')->latest()->limit(5)])
            ->orderBy('montant', 'asc')
            ->get();

        return Inertia::render('SuperAdmin/Abonnements/Index', [
            'abonnements' => $abonnements,
        ]);
    }

    public function storeAbonnement(Request $request)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'nom'                 => 'required|string|max:120',
            'description'         => 'nullable|string',
            'montant'             => 'required|numeric|min:0',
            'duree_mois'          => 'required|integer|min:1',
            'frais_gestion_cycle' => 'required|numeric|min:0',
        ]);

        $abonnement = Abonnement::create([
            'nom'                 => $validated['nom'],
            'description'         => $validated['description'] ?? null,
            'montant'             => $validated['montant'],
            'duree_mois'          => $validated['duree_mois'],
            'frais_gestion_cycle' => $validated['frais_gestion_cycle'],
            'statut'              => 'actif',
        ]);

        AuditLog::create([
            'user_id'           => auth()->id(),
            'action'            => 'creation_abonnement',
            'model_type'        => 'Abonnement',
            'model_id'          => $abonnement->id,
            'nouvelles_valeurs' => $abonnement->toArray(),
            'ip_address'        => $request->ip(),
        ]);

        return back()->with('success', 'Formule d\'abonnement créée avec succès.');
    }

    public function updateAbonnement(Request $request, Abonnement $abonnement)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'nom'                 => 'required|string|max:120',
            'description'         => 'nullable|string',
            'montant'             => 'required|numeric|min:0',
            'duree_mois'          => 'required|integer|min:1',
            'frais_gestion_cycle' => 'required|numeric|min:0',
        ]);

        $anciennes = $abonnement->toArray();
        $abonnement->update($validated);

        AuditLog::create([
            'user_id'           => auth()->id(),
            'action'            => 'modification_abonnement',
            'model_type'        => 'Abonnement',
            'model_id'          => $abonnement->id,
            'anciennes_valeurs' => $anciennes,
            'nouvelles_valeurs' => $validated,
            'ip_address'        => $request->ip(),
        ]);

        return back()->with('success', 'Formule d\'abonnement mise à jour.');
    }

    public function toggleAbonnement(Request $request, Abonnement $abonnement)
    {
        $this->checkSuperAdmin();

        $nouveauStatut = $abonnement->statut === 'actif' ? 'inactif' : 'actif';
        $abonnement->update(['statut' => $nouveauStatut]);

        AuditLog::create([
            'user_id'           => auth()->id(),
            'action'            => 'modification_abonnement',
            'model_type'        => 'Abonnement',
            'model_id'          => $abonnement->id,
            'nouvelles_valeurs' => ['statut' => $nouveauStatut],
            'ip_address'        => $request->ip(),
        ]);

        return back()->with('success', 'Statut de l\'abonnement mis à jour.');
    }

    /**
     * Super Admin : Liste des souscriptions vendues & gestion des clés
     */
    public function souscriptions()
    {
        $this->checkSuperAdmin();

        $souscriptions = SouscriptionAbonnement::with(['abonnement', 'cleAcces.association'])
            ->latest('id')
            ->get();

        $abonnements = Abonnement::where('statut', 'actif')
            ->orderBy('montant', 'asc')
            ->get();

        return Inertia::render('SuperAdmin/Souscriptions/Index', [
            'souscriptions' => $souscriptions,
            'abonnements'   => $abonnements,
        ]);
    }

    public function storeSouscription(Request $request)
    {
        $this->checkSuperAdmin();

        $validated = $request->validate([
            'abonnement_id' => 'required|exists:abonnements,id',
            'nom'           => 'required|string|max:120',
            'prenom'        => 'required|string|max:120',
            'email'         => 'required|email|max:190',
            'telephone'     => 'required|string|max:40',
        ]);

        $abonnement = Abonnement::findOrFail($validated['abonnement_id']);

        $cle = CleAcces::where('statut', 'non_utilise')
            ->whereDoesntHave('souscription')
            ->first();

        if (!$cle) {
            $codeCle = strtoupper(Str::random(5) . '-' . Str::random(5) . '-' . Str::random(5));
            $cle = CleAcces::create([
                'cle'    => $codeCle,
                'statut' => 'non_utilise',
            ]);
        }

        $souscription = SouscriptionAbonnement::create([
            'abonnement_id'      => $abonnement->id,
            'nom'                => $validated['nom'],
            'prenom'             => $validated['prenom'],
            'email'              => $validated['email'],
            'telephone'          => $validated['telephone'],
            'montant_paye'       => $abonnement->montant,
            'reference_paiement' => 'ENT-' . strtoupper(Str::random(10)),
            'cle_acces_id'       => $cle->id,
            'statut'             => 'paye',
            'date_souscription'  => now(),
        ]);

        try {
            MailNotification::route('mail', $validated['email'])
                ->notify(new SubscriptionAccessKeyNotification($cle->cle));
        } catch (\Throwable $e) {
            Log::info("Clé souscription entreprise pour {$validated['email']} : {$cle->cle}");
        }

        Notification::create([
            'type'    => 'cle_envoyee',
            'titre'   => 'Souscription enregistrée en entreprise',
            'message' => "Souscription {$abonnement->nom} enregistrée pour {$validated['prenom']} {$validated['nom']} ({$validated['email']}). Clé {$cle->cle} attribuée.",
            'lue'     => false,
        ]);

        AuditLog::create([
            'user_id'           => auth()->id(),
            'action'            => 'souscription_abonnement',
            'model_type'        => 'SouscriptionAbonnement',
            'model_id'          => $souscription->id,
            'nouvelles_valeurs' => [
                'abonnement_id' => $abonnement->id,
                'email'         => $validated['email'],
                'cle'           => $cle->cle,
                'mode'          => 'entreprise',
            ],
            'ip_address'        => $request->ip(),
        ]);

        return back()->with('success', "Souscription enregistrée. Clé {$cle->cle} générée et envoyée à {$validated['email']}.");
    }

    public function renvoyerCleSouscription(Request $request, SouscriptionAbonnement $souscription)
    {
        $this->checkSuperAdmin();

        $souscription->load('cleAcces');
        if (!$souscription->cleAcces) {
            return back()->with('error', 'Aucune clé associée à cette souscription.');
        }

        try {
            MailNotification::route('mail', $souscription->email)
                ->notify(new SubscriptionAccessKeyNotification($souscription->cleAcces->cle));
        } catch (\Throwable $e) {
            Log::info("Renvoi clé pour {$souscription->email} : {$souscription->cleAcces->cle}");
        }

        Notification::create([
            'type'    => 'cle_envoyee',
            'titre'   => 'Clé d\'activation renvoyée',
            'message' => "La clé {$souscription->cleAcces->cle} a été renvoyée à {$souscription->email}.",
            'lue'     => false,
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
                'user_id'           => auth()->id(),
                'action'            => 'revocation_cle',
                'model_type'        => 'CleAcces',
                'model_id'          => $souscription->cleAcces->id,
                'nouvelles_valeurs' => ['statut' => 'revoque', 'motif' => 'Régénération'],
                'ip_address'        => $request->ip(),
            ]);
        }

        $codeCle = strtoupper(Str::random(5) . '-' . Str::random(5) . '-' . Str::random(5));
        $nouvelleCle = CleAcces::create([
            'cle'    => $codeCle,
            'statut' => 'non_utilise',
        ]);

        $souscription->update(['cle_acces_id' => $nouvelleCle->id]);

        Notification::create([
            'type'    => 'cle_generee',
            'titre'   => 'Nouvelle clé régénérée',
            'message' => "La clé {$nouvelleCle->cle} a été régénérée pour {$souscription->email}.",
            'lue'     => false,
        ]);

        AuditLog::create([
            'user_id'           => auth()->id(),
            'action'            => 'generation_cle',
            'model_type'        => 'CleAcces',
            'model_id'          => $nouvelleCle->id,
            'nouvelles_valeurs' => ['cle' => $nouvelleCle->cle],
            'ip_address'        => $request->ip(),
        ]);

        try {
            MailNotification::route('mail', $souscription->email)
                ->notify(new SubscriptionAccessKeyNotification($nouvelleCle->cle));
        } catch (\Throwable $e) {
            Log::info("Clé régénérée pour {$souscription->email} : {$nouvelleCle->cle}");
        }

        return back()->with('success', "Nouvelle clé {$nouvelleCle->cle} générée et envoyée à {$souscription->email}.");
    }

    public function revoquerCleSouscription(Request $request, SouscriptionAbonnement $souscription)
    {
        $this->checkSuperAdmin();

        if (!$souscription->cleAcces) {
            return back()->with('error', 'Aucune clé à révoquer.');
        }

        $souscription->cleAcces->update(['statut' => 'revoque']);

        AuditLog::create([
            'user_id'           => auth()->id(),
            'action'            => 'revocation_cle',
            'model_type'        => 'CleAcces',
            'model_id'          => $souscription->cleAcces->id,
            'nouvelles_valeurs' => ['statut' => 'revoque', 'souscription_id' => $souscription->id],
            'ip_address'        => $request->ip(),
        ]);

        return back()->with('success', 'Clé révoquée avec succès.');
    }
}
