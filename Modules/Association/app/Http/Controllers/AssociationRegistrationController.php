<?php

namespace Modules\Association\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Users;
use App\Services\TemporaryPasswordService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Modules\Abonnement\Models\Abonnement;
use Modules\Abonnement\Models\AssociationAbonnement;
use Modules\Abonnement\Models\SouscriptionAbonnement;
use Modules\Association\Models\Association;
use Modules\Association\Models\AssociationMoyenPaiement;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\Charte;
use Modules\Association\Models\CleAcces;
use Modules\Association\Models\Devise;
use Modules\Association\Models\MoyenPaiement;
use Modules\Association\Models\Periodicite;
use Modules\Association\Models\Permission;
use Modules\Association\Models\Role;
use Modules\Association\Models\StatutMembre;
use Modules\Association\Models\StatutUser;
use Modules\Gestionnaire\Models\Notification;

class AssociationRegistrationController extends Controller
{
    /**
     * Étape 1 : Choix de l'abonnement (avant la saisie de la clé d'accès)
     */
    public function showAbonnement()
    {
        $abonnements = Abonnement::where('statut', 'actif')
            ->orderBy('montant')
            ->get();

        return Inertia::render('Landing/ChoisirAbonnement', [
            'abonnements' => $abonnements,
            'moyensPaiement' => MoyenPaiement::pourAbonnement(),
        ]);
    }

    /**
     * Étape 2 : Formulaire clé d'accès & informations de l'association.
     *
     * La création d'une association commence toujours par l'achat de
     * l'abonnement (étape 1). On n'affiche le formulaire de création que si
     * l'utilisateur possède déjà une clé (`?cle=...`) ou demande explicitement
     * à saisir une clé existante (`?mode=cle`).
     */
    public function showStep1(Request $request)
    {
        $authUser = Auth::user();
        $isSuperAdmin = $authUser && method_exists($authUser, 'isSuperAdmin') && $authUser->isSuperAdmin();

        if (! $request->filled('cle') && $request->query('mode') !== 'cle' && ! $isSuperAdmin) {
            return $this->showAbonnement();
        }

        $moyensPaiement = MoyenPaiement::actifsPourAssociation(null)
            ->map(fn (MoyenPaiement $m) => [
                'id' => $m->id,
                'code_paiement' => $m->code_paiement,
                'nom_paiement' => $m->nom_paiement,
                'description' => $m->description,
                'type_paiement' => $m->type_paiement,
            ])
            ->values();

        return Inertia::render('Landing/CreerAssociationStep1', [
            'clePrefill' => (string) $request->query('cle', ''),
            'moyensPaiement' => $moyensPaiement,
        ]);
    }

    /**
     * Étape 1 : Validation clé & Création de l'association
     */
    public function postStep1(Request $request)
    {
        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'cle_acces' => 'required|string',
            'adresse' => 'nullable|string|max:255',
            'moyens_paiement' => 'nullable|array',
            'moyens_paiement.*' => 'integer|exists:moyens_paiement,id',
            'moyen_paiement' => 'nullable|string|max:255',
        ], [
            'nom.required' => 'Le nom de l\'association est obligatoire.',
            'cle_acces.required' => 'La clé d\'accès entreprise est obligatoire.',
        ]);

        // Vérifier la clé d'accès (recherche par hash, jamais par valeur en clair)
        $cle = CleAcces::findByCle($validated['cle_acces']);

        if (! $cle) {
            return back()->withErrors(['cle_acces' => 'Cette clé d\'accès est invalide.']);
        }

        if ($cle->statut !== 'non_utilise') {
            return back()->withErrors(['cle_acces' => 'Cette clé d\'accès a déjà été utilisée ou a été révoquée.']);
        }

        $moyensChoisis = collect();
        if (! empty($validated['moyens_paiement'])) {
            $moyensChoisis = MoyenPaiement::actifsPourAssociation(null)
                ->whereIn('id', array_map('intval', $validated['moyens_paiement']))
                ->values();
        }

        $moyenPaiementLibelle = $moyensChoisis->isNotEmpty()
            ? mb_substr($moyensChoisis->pluck('nom_paiement')->implode(', '), 0, 255)
            : ($validated['moyen_paiement'] ?? null);

        DB::beginTransaction();
        try {
            // Créer l'association avec statut 'en_activite'
            $association = Association::create([
                'nom' => $validated['nom'],
                'adresse' => $validated['adresse'] ?? null,
                'moyen_paiement' => $moyenPaiementLibelle,
                'statut' => 'en_activite',
            ]);

            // Marquer la clé comme utilisée
            $cle->update([
                'association_id' => $association->id,
                'statut' => 'utilise',
            ]);

            // Associer l'abonnement lié à cette clé (si souscription payée)
            $souscription = SouscriptionAbonnement::where('cle_acces_id', $cle->id)
                ->where('statut', 'paye')
                ->with('abonnement')
                ->latest('id')
                ->first();

            if ($souscription && $souscription->abonnement) {
                $dureeMois = max(1, (int) $souscription->abonnement->duree_mois);
                AssociationAbonnement::create([
                    'association_id' => $association->id,
                    'abonnement_id' => $souscription->abonnement_id,
                    'date_debut' => now()->toDateString(),
                    'date_fin' => now()->addMonths($dureeMois)->toDateString(),
                    'statut' => 'actif',
                ]);
            }

            // Cloner ou créer les rôles et permissions par défaut pour cette association
            $this->seedDefaultAssociationData($association->id);

            // Activer uniquement le(s) moyen(s) de paiement choisi(s) comme principal, et désactiver les autres.
            $this->syncInitialPaymentMethods(
                $association->id,
                $moyensChoisis->isNotEmpty()
                    ? $moyensChoisis->pluck('id')->all()
                    : ($validated['moyen_paiement'] ?? null)
            );

            // Notification création association
            Notification::create([
                'association_id' => $association->id,
                'type' => 'creation_association',
                'titre' => "Nouvelle association créée : {$association->nom}",
                'message' => "L'association « {$association->nom} » a été créée avec succès.",
                'lue' => false,
            ]);

            // Audit log
            AuditLog::create([
                'association_id' => $association->id,
                'action' => 'creation_association',
                'model_type' => 'Association',
                'model_id' => $association->id,
                'nouvelles_valeurs' => $association->toArray(),
                'ip_address' => $request->ip(),
            ]);

            DB::commit();

            // Preuve de continuité liée à la session serveur (empêche tout accès
            // direct aux étapes suivantes via un simple identifiant d'association).
            $request->session()->put('association_registration_id', (int) $association->id);
            $request->session()->put('association_registration_expires_at', now()->addHours(2)->timestamp);

            return redirect()->route('association.step2', ['association' => $association->id]);
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'Erreur lors de la création : '.$e->getMessage()]);
        }
    }

    private function assertRegistrationSession(Request $request, Association $association): void
    {
        $authUser = Auth::guard('web')->user();
        if ($authUser && method_exists($authUser, 'isSuperAdmin') && $authUser->isSuperAdmin()) {
            return;
        }

        $sessionAssocId = $request->session()->get('association_registration_id');
        $expiresAt = (int) $request->session()->get('association_registration_expires_at', 0);

        if ($sessionAssocId === null
            || (int) $sessionAssocId !== (int) $association->id
            || $expiresAt <= time()
        ) {
            abort(403, 'Session d\'inscription expirée ou non autorisée pour cette association.');
        }
    }

    /**
     * Étape 3 : Formulaire de création du premier gestionnaire (rôle gestionnaire uniquement)
     */
    public function showStep2(Request $request, Association $association)
    {
        $this->assertRegistrationSession($request, $association);

        return Inertia::render('Landing/CreerAssociationStep2', [
            'association' => $association,
        ]);
    }

    /**
     * Étape 3 : Sauvegarde du premier gestionnaire (rôle forcé côté serveur)
     */
    public function postStep2(Request $request, Association $association, TemporaryPasswordService $temporaryPasswords)
    {
        $this->assertRegistrationSession($request, $association);

        // Empêche la création d'un second gestionnaire via réutilisation de l'étape.
        if (Users::withoutGlobalScopes()->where('association_id', $association->id)->exists()) {
            abort(403, 'Le compte gestionnaire initial de cette association a déjà été créé.');
        }
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
        ], [
            'email.unique' => 'Cette adresse email est déjà utilisée.',
        ]);

        $adminRole = Role::premierRoleAssociation();

        if (! $adminRole) {
            return back()->withErrors([
                'error' => 'Le rôle gestionnaire de cette association est introuvable.',
            ]);
        }

        $admin = Users::create([
            'association_id' => $association->id,
            'role_id' => $adminRole->id,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Str::password(24, letters: true, numbers: true, symbols: true, spaces: false),
            'role' => $adminRole->nom,
            'force_password_change' => true,
            'mfa_enabled' => true,
        ]);
        $temporaryPasswords->issue($admin);

        AuditLog::create([
            'association_id' => $association->id,
            'user_id' => $admin->id,
            'action' => 'creation_admin_association',
            'model_type' => 'Users',
            'model_id' => $admin->id,
            'nouvelles_valeurs' => ['email' => $admin->email, 'name' => $admin->name],
            'ip_address' => $request->ip(),
        ]);

        return redirect()->route('association.step3', ['association' => $association->id]);
    }

    /**
     * Étape 3 : Documents de charte & organigramme (Optionnels)
     */
    public function showStep3(Request $request, Association $association)
    {
        $this->assertRegistrationSession($request, $association);

        return Inertia::render('Landing/CreerAssociationStep3', [
            'association' => $association,
        ]);
    }

    /**
     * Étape 3 : Sauvegarde de la charte / organigramme
     */
    public function postStep3(Request $request, Association $association)
    {
        $this->assertRegistrationSession($request, $association);
        $validated = $request->validate([
            'doc_charte' => 'nullable|file|mimes:pdf|max:10240',
            'doc_organigramme' => 'nullable|file|mimes:pdf|max:10240',
            'contenu' => 'nullable|string',
            'contenu_organigramme' => 'nullable|string',
        ]);

        $docChartePath = null;
        if ($request->hasFile('doc_charte')) {
            $docChartePath = $request->file('doc_charte')->store('chartes/'.$association->id, 'public');
        }

        $docOrgaPath = null;
        if ($request->hasFile('doc_organigramme')) {
            $docOrgaPath = $request->file('doc_organigramme')->store('organigrammes/'.$association->id, 'public');
        }

        if ($docChartePath || $docOrgaPath || ! empty($validated['contenu']) || ! empty($validated['contenu_organigramme'])) {
            Charte::create([
                'association_id' => $association->id,
                'contenu' => $validated['contenu'] ?? null,
                'doc_charte' => $docChartePath,
                'doc_organigramme' => $docOrgaPath,
                'contenu_organigramme' => $validated['contenu_organigramme'] ?? null,
            ]);
        }

        AuditLog::create([
            'association_id' => $association->id,
            'user_id' => Auth::id(),
            'action' => 'creation_charte_association',
            'model_type' => 'Association',
            'model_id' => $association->id,
            'nouvelles_valeurs' => [
                'doc_charte' => (bool) $docChartePath,
                'doc_organigramme' => (bool) $docOrgaPath,
            ],
            'ip_address' => $request->ip(),
        ]);

        $request->session()->forget(['association_registration_id', 'association_registration_expires_at']);

        if (Auth::guard('web')->check() && Auth::guard('web')->user()?->isSuperAdmin()) {
            return redirect()->route('superadmin.associations')
                ->with('success', "L'association « {$association->nom} » a été créée avec succès.");
        }

        return redirect()->route('login')->with('success', 'Votre association et le compte gestionnaire ont été créés avec succès ! Vous pouvez maintenant vous connecter.');
    }

    /**
     * Cloner les données par défaut de la plateforme pour une nouvelle association
     */
    public function seedDefaultAssociationData(int $associationId): void
    {
        // Les rôles restent globaux et sont personnalisés par association via
        // association_role_settings ; seules les permissions sont clonées.
        $defaultPerms = Permission::withoutGlobalScopes()->whereNull('association_id')->get();
        $permMap = [];
        foreach ($defaultPerms as $defPerm) {
            $newPerm = Permission::create([
                'association_id' => $associationId,
                'nom' => $defPerm->nom,
                'description' => $defPerm->description,
                'groupe' => $defPerm->groupe,
                'est_defaut' => false,
            ]);
            $permMap[$defPerm->id] = $newPerm->id;
        }

        // 3. Statuts membres
        $defaultStatutsMembres = StatutMembre::withoutGlobalScopes()->whereNull('association_id')->get();
        foreach ($defaultStatutsMembres as $sm) {
            StatutMembre::create([
                'association_id' => $associationId,
                'code_statut' => $sm->code_statut,
                'description_statut' => $sm->description_statut,
                'est_defaut' => false,
                'actif' => $sm->actif,
            ]);
        }

        // 5. Statuts Users
        $defaultStatutsUsers = StatutUser::withoutGlobalScopes()->whereNull('association_id')->get();
        foreach ($defaultStatutsUsers as $su) {
            StatutUser::create([
                'association_id' => $associationId,
                'code_statut' => $su->code_statut,
                'description_statut' => $su->description_statut,
                'est_defaut' => false,
                'actif' => $su->actif,
            ]);
        }

        // 6. Périodicités
        $defaultPeriodicites = Periodicite::withoutGlobalScopes()->whereNull('association_id')->get();
        foreach ($defaultPeriodicites as $p) {
            Periodicite::create([
                'association_id' => $associationId,
                'code_periodicite' => $p->code_periodicite,
                'description' => $p->description,
                'duree_jours' => $p->duree_jours,
                'duree_mois' => $p->duree_mois,
                'est_defaut' => false,
                'actif' => $p->actif,
            ]);
        }

        // 7. Devises
        $defaultDevises = Devise::withoutGlobalScopes()->whereNull('association_id')->get();
        foreach ($defaultDevises as $d) {
            Devise::create([
                'association_id' => $associationId,
                'code_devise' => $d->code_devise,
                'nom_devise' => $d->nom_devise,
                'est_defaut' => false,
            ]);
        }
    }

    public function syncInitialPaymentMethods(int $associationId, string|array|null $moyenPrincipal): void
    {
        $moyensGlobaux = MoyenPaiement::where('plateforme_seulement', false)
            ->where(function ($q) {
                $q->where('est_global', true)->orWhereNull('association_id');
            })
            ->get();

        if (is_array($moyenPrincipal)) {
            $matchedIds = $moyensGlobaux
                ->whereIn('id', array_map('intval', $moyenPrincipal))
                ->pluck('id')
                ->all();

            if ($matchedIds === []) {
                return;
            }

            foreach ($moyensGlobaux as $m) {
                $estActif = $m->statut === 'actif' && in_array($m->id, $matchedIds, true);
                AssociationMoyenPaiement::updateOrCreate(
                    [
                        'association_id' => $associationId,
                        'moyen_paiement_id' => $m->id,
                    ],
                    [
                        'statut' => $estActif ? 'actif' : 'inactif',
                    ]
                );
            }

            return;
        }

        $choix = mb_strtolower(trim((string) $moyenPrincipal));
        if ($choix === '') {
            return;
        }

        $codesActifs = [];
        if (str_contains($choix, 'mobile money')) {
            $codesActifs = ['WAVE', 'ORANGE_MONEY', 'MTN_MOMO'];
        } elseif (str_contains($choix, 'espèce') || str_contains($choix, 'espece')) {
            $codesActifs = ['ESPECES'];
        } elseif (str_contains($choix, 'virement')) {
            $codesActifs = ['VIREMENT_BANCAIRE'];
        }

        $matchedIds = $moyensGlobaux->filter(function (MoyenPaiement $m) use ($codesActifs, $choix) {
            if ($codesActifs !== [] && in_array(strtoupper((string) $m->code_paiement), $codesActifs, true)) {
                return true;
            }

            return mb_strtolower((string) $m->code_paiement) === $choix
                || mb_strtolower((string) $m->nom_paiement) === $choix;
        })->pluck('id')->all();

        if ($matchedIds === []) {
            return;
        }

        foreach ($moyensGlobaux as $m) {
            $estActif = $m->statut === 'actif' && in_array($m->id, $matchedIds, true);
            AssociationMoyenPaiement::updateOrCreate(
                [
                    'association_id' => $associationId,
                    'moyen_paiement_id' => $m->id,
                ],
                [
                    'statut' => $estActif ? 'actif' : 'inactif',
                ]
            );
        }
    }
}
