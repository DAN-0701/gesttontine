<?php

namespace Modules\Association\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Modules\Abonnement\Models\Abonnement;
use Modules\Abonnement\Models\AssociationAbonnement;
use Modules\Abonnement\Models\SouscriptionAbonnement;
use Modules\Administration\Models\Notification;
use Modules\Association\Models\Association;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\Charte;
use Modules\Association\Models\CleAcces;
use Modules\Association\Models\Devise;
use Modules\Association\Models\Periodicite;
use Modules\Association\Models\Permission;
use Modules\Association\Models\Role;
use Modules\Association\Models\RolePermission;
use Modules\Association\Models\StatutMembre;
use Modules\Association\Models\StatutUser;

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
        if (! $request->filled('cle') && $request->query('mode') !== 'cle') {
            return $this->showAbonnement();
        }

        return Inertia::render('Landing/CreerAssociationStep1', [
            'clePrefill' => (string) $request->query('cle', ''),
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

        DB::beginTransaction();
        try {
            // Créer l'association avec statut 'en_activite'
            $association = Association::create([
                'nom' => $validated['nom'],
                'adresse' => $validated['adresse'] ?? null,
                'moyen_paiement' => $validated['moyen_paiement'] ?? null,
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

            // Notification création association
            Notification::create([
                'association_id' => $association->id,
                'type' => 'creation_association',
                'titre' => "Nouvelle association créée : {$association->nom}",
                'message' => "L'association « {$association->nom} » a été créée avec la clé {$cle->cle}.",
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

            return redirect()->route('association.step2', ['association' => $association->id]);
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'Erreur lors de la création : '.$e->getMessage()]);
        }
    }

    /**
     * Étape 3 : Formulaire de création du premier administrateur (rôle administrateur uniquement)
     */
    public function showStep2(Association $association)
    {
        $adminRole = Role::where('association_id', $association->id)
            ->where('nom', 'administrateur')
            ->first();

        return Inertia::render('Landing/CreerAssociationStep2', [
            'association' => $association,
            'adminRole' => $adminRole ? [
                'id' => $adminRole->id,
                'nom' => $adminRole->nom,
                'description' => $adminRole->description,
            ] : null,
        ]);
    }

    /**
     * Étape 3 : Sauvegarde du premier administrateur (rôle forcé côté serveur)
     */
    public function postStep2(Request $request, Association $association)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => [
                'required',
                'string',
                'min:10',
                'regex:/[a-z]/',      // au moins une minuscule
                'regex:/[A-Z]/',      // au moins une majuscule
                'regex:/[0-9]/',      // au moins un chiffre
                'regex:/[@$!%*#?&-_]/', // au moins un symbole
            ],
        ], [
            'password.min' => 'Le mot de passe doit comporter au moins 10 caractères.',
            'password.regex' => 'Le mot de passe doit contenir au moins une majuscule, une minuscule, un chiffre et un symbole spécial (@$!%*#?&-_).',
            'email.unique' => 'Cette adresse email est déjà utilisée.',
        ]);

        $adminRole = Role::where('association_id', $association->id)
            ->where('nom', 'administrateur')
            ->first();

        if (! $adminRole) {
            return back()->withErrors([
                'error' => 'Le rôle administrateur de cette association est introuvable.',
            ]);
        }

        $admin = Users::create([
            'association_id' => $association->id,
            'role_id' => $adminRole->id,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => 'administrateur',
            'force_password_change' => false,
        ]);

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
    public function showStep3(Association $association)
    {
        return Inertia::render('Landing/CreerAssociationStep3', [
            'association' => $association,
        ]);
    }

    /**
     * Étape 3 : Sauvegarde de la charte / organigramme
     */
    public function postStep3(Request $request, Association $association)
    {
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

        return redirect()->route('login')->with('success', 'Votre association et le compte administrateur ont été créés avec succès ! Vous pouvez maintenant vous connecter.');
    }

    /**
     * Cloner les données par défaut de la plateforme pour une nouvelle association
     */
    private function seedDefaultAssociationData(int $associationId): void
    {
        // 1. Rôles
        $defaultRoles = Role::whereNull('association_id')->get();
        $roleMap = [];
        foreach ($defaultRoles as $defRole) {
            $newRole = Role::create([
                'association_id' => $associationId,
                'nom' => $defRole->nom,
                'description' => $defRole->description,
                'statut' => true,
                'est_defaut' => false,
            ]);
            $roleMap[$defRole->id] = $newRole->id;
        }

        // 2. Permissions
        $defaultPerms = Permission::whereNull('association_id')->get();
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

        // 3. Liaison Rôles - Permissions
        $defaultRolePerms = RolePermission::whereIn('role_id', array_keys($roleMap))->get();
        foreach ($defaultRolePerms as $rp) {
            if (isset($roleMap[$rp->role_id]) && isset($permMap[$rp->permission_id])) {
                RolePermission::create([
                    'role_id' => $roleMap[$rp->role_id],
                    'permission_id' => $permMap[$rp->permission_id],
                ]);
            }
        }

        // 4. Statuts membres
        $defaultStatutsMembres = StatutMembre::whereNull('association_id')->get();
        foreach ($defaultStatutsMembres as $sm) {
            StatutMembre::create([
                'association_id' => $associationId,
                'code_statut' => $sm->code_statut,
                'description_statut' => $sm->description_statut,
                'est_defaut' => false,
            ]);
        }

        // 5. Statuts Users
        $defaultStatutsUsers = StatutUser::whereNull('association_id')->get();
        foreach ($defaultStatutsUsers as $su) {
            StatutUser::create([
                'association_id' => $associationId,
                'code_statut' => $su->code_statut,
                'description_statut' => $su->description_statut,
                'est_defaut' => false,
            ]);
        }

        // 6. Périodicités
        $defaultPeriodicites = Periodicite::whereNull('association_id')->get();
        foreach ($defaultPeriodicites as $p) {
            Periodicite::create([
                'association_id' => $associationId,
                'code_periodicite' => $p->code_periodicite,
                'description' => $p->description,
                'duree_jours' => $p->duree_jours,
                'duree_mois' => $p->duree_mois,
                'est_defaut' => false,
            ]);
        }

        // 7. Devises
        $defaultDevises = Devise::whereNull('association_id')->get();
        foreach ($defaultDevises as $d) {
            Devise::create([
                'association_id' => $associationId,
                'code_devise' => $d->code_devise,
                'nom_devise' => $d->nom_devise,
                'est_defaut' => false,
            ]);
        }
    }
}
