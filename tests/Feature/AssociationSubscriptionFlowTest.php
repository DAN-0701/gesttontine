<?php

namespace Tests\Feature;

use App\Models\MfaLoginChallenge;
use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Abonnement\Models\Abonnement;
use Modules\Abonnement\Models\AssociationAbonnement;
use Modules\Abonnement\Models\SouscriptionAbonnement;
use Modules\Association\Models\Association;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\CleAcces;
use Modules\Association\Models\MemberAccount;
use Modules\Association\Models\MoyenPaiement;
use Tests\TestCase;

class AssociationSubscriptionFlowTest extends TestCase
{
    use RefreshDatabase;

    private function userForRenewal(bool $mfaEnabled = false, ?string $roleName = null): array
    {
        $roleName ??= $mfaEnabled ? 'administrateur' : 'responsable_operations';
        $associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Renouvellement',
            'statut' => 'en_activite',
        ]);
        $roleId = DB::table('roles')->insertGetId([
            'association_id' => null,
            'nom' => $roleName,
            'description' => 'Administrateur de test',
            'statut' => true,
            'est_defaut' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = Users::create([
            'association_id' => $associationId,
            'role_id' => $roleId,
            'name' => 'Admin Renouvellement',
            'email' => 'renouvellement@example.test',
            'password' => bcrypt('secret'),
            'role' => $roleName,
            'mfa_enabled' => $mfaEnabled,
        ]);

        return [$associationId, $user];
    }

    private function grantPermission(Users $user, string $permission): void
    {
        $permissionId = DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', $permission)
            ->value('id');

        $this->assertNotNull($permissionId, "La permission {$permission} doit exister.");

        DB::table('roles_permissions')->insertOrIgnore([
            'role_id' => $user->role_id,
            'permission_id' => $permissionId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createExpiredSubscription(int $associationId, int $abonnementId, string $status = 'actif'): void
    {
        AssociationAbonnement::create([
            'association_id' => $associationId,
            'abonnement_id' => $abonnementId,
            'date_debut' => today()->subMonths(4)->toDateString(),
            'date_fin' => today()->subDays(1)->toDateString(),
            'statut' => $status,
            'type_changement' => 'souscription',
        ]);
    }

    private function recordExpirationSuspension(int $associationId): void
    {
        AuditLog::create([
            'association_id' => $associationId,
            'action' => 'suspension_abonnement',
            'model_type' => 'Association',
            'model_id' => $associationId,
            'nouvelles_valeurs' => ['statut' => 'suspendue', 'motif' => 'abonnement_expire'],
        ]);
    }

    private function subscriptionReturn(int $associationId, int $abonnementId): SouscriptionAbonnement
    {
        return SouscriptionAbonnement::create([
            'abonnement_id' => $abonnementId,
            'association_id' => $associationId,
            'nom' => 'Admin',
            'prenom' => 'Test',
            'email' => 'renouvellement@example.test',
            'telephone' => '0700000000',
            'montant_paye' => 10000,
            'reference_paiement' => 'ASA_TEST_RETOUR',
            'statut' => 'paye',
            'date_souscription' => now(),
        ]);
    }

    private function creerAbonnement(): Abonnement
    {
        return Abonnement::create([
            'nom' => 'Pack Test',
            'description' => 'Formule utilisée pour les tests du parcours.',
            'montant' => 10000,
            'duree_mois' => 3,
            'frais_gestion_cycle' => 500,
            'statut' => 'actif',
        ]);
    }

    public function test_la_creation_dune_association_commence_par_le_choix_de_labonnement(): void
    {
        $this->creerAbonnement();

        $this->get('/creer-association')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Landing/ChoisirAbonnement')
                ->has('abonnements'));
    }

    public function test_le_formulaire_dassociation_reste_accessible_avec_une_cle_ou_en_mode_cle(): void
    {
        $this->get('/creer-association?mode=cle')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Landing/CreerAssociationStep1'));

        $this->get('/creer-association?cle=CLE-TEST-123')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Landing/CreerAssociationStep1')
                ->where('clePrefill', 'CLE-TEST-123'));
    }

    public function test_la_page_accueil_propose_les_moyens_de_paiement_abonnement(): void
    {
        $this->creerAbonnement();

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Landing/Index')
                ->has('moyensPaiement')
                ->has('abonnements'));
    }

    public function test_la_creation_dassociation_accepte_plusieurs_moyens_de_paiement(): void
    {
        $moyens = MoyenPaiement::actifsPourAssociation(null)->take(2)->values();
        $this->assertCount(2, $moyens, 'Deux moyens de paiement globaux actifs sont necessaires.');

        CleAcces::create(['cle' => 'CLE-MULTI-PAIEMENT', 'statut' => 'non_utilise']);

        $this->post('/creer-association', [
            'nom' => 'Association Multi Paiements',
            'cle_acces' => 'CLE-MULTI-PAIEMENT',
            'moyens_paiement' => $moyens->pluck('id')->all(),
        ])->assertRedirect();

        $association = Association::withoutGlobalScopes()
            ->where('nom', 'Association Multi Paiements')
            ->firstOrFail();

        $this->assertSame(
            $moyens->pluck('nom_paiement')->implode(', '),
            $association->moyen_paiement
        );

        foreach ($moyens as $moyen) {
            $this->assertDatabaseHas('association_moyens_paiement', [
                'association_id' => $association->id,
                'moyen_paiement_id' => $moyen->id,
                'statut' => 'actif',
            ]);
        }
    }

    public function test_achat_dun_abonnement_puis_creation_dassociation_active_le_pack(): void
    {
        $abonnement = $this->creerAbonnement();
        foreach ([
            [
                'table' => 'statuts_membres',
                'code' => 'statut_global_inactif_test',
                'description' => 'Statut membre désactivé',
                'extra' => [],
            ],
            [
                'table' => 'statuts_users',
                'code' => 'statut_user_global_inactif_test',
                'description' => 'Statut utilisateur désactivé',
                'extra' => [],
            ],
            [
                'table' => 'periodicites',
                'code' => 'periodicite_globale_inactive_test',
                'description' => 'Périodicité désactivée',
                'extra' => ['duree_jours' => 14, 'duree_mois' => 0],
            ],
        ] as $default) {
            $codeColumn = $default['table'] === 'periodicites' ? 'code_periodicite' : 'code_statut';
            $descriptionColumn = $default['table'] === 'periodicites' ? 'description' : 'description_statut';
            DB::table($default['table'])->insert(array_merge([
                'association_id' => null,
                $codeColumn => $default['code'],
                $descriptionColumn => $default['description'],
                'est_defaut' => true,
                'actif' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ], $default['extra']));
        }

        // Rôle historique conservé pour vérifier que le gestionnaire reste prioritaire.
        $adminRoleId = DB::table('roles')->insertGetId([
            'association_id' => null,
            'nom' => 'administrateur',
            'description' => 'Administrateur de l\'association - Pleins pouvoirs',
            'statut' => true,
            'est_defaut' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 1. Souscription publique (paiement simulé en local/testing)
        $response = $this->postJson('/abonnements/souscrire', [
            'abonnement_id' => $abonnement->id,
            'nom' => 'Dupont',
            'prenom' => 'Jean',
            'email' => 'jean.dupont@example.test',
            'telephone' => '0700000000',
        ])->assertOk()->assertJson(['success' => true]);

        $reference = $response->json('reference');
        $souscription = SouscriptionAbonnement::where('reference_paiement', $reference)->firstOrFail();
        $this->assertSame('en_attente', $souscription->statut);

        // Le simulateur doit exposer le tarif réel de la formule : montant_paye
        // vaut 0 tant que le paiement n'est pas validé, mais l'abonnement porte
        // le montant à afficher (évite le « 0 FCFA »).
        $this->get("/abonnements/simulate/{$reference}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Landing/AbonnementSimulate')
                ->where('souscription.montant_paye', '0.00')
                ->where('souscription.abonnement.montant', '10000.00'));

        // 2. Validation du paiement simulé : une clé d'accès est attribuée
        $this->post("/abonnements/simulate/{$reference}", ['decision' => 'accepte'])
            ->assertRedirect(route('abonnements.resultat', ['reference' => $reference]));

        $souscription->refresh();
        $this->assertSame('paye', $souscription->statut);
        $this->assertNotNull($souscription->cle_acces_id);

        $cle = CleAcces::findOrFail($souscription->cle_acces_id);

        // 3. Création de l'association avec la clé reçue après paiement
        $this->post('/creer-association', [
            'nom' => 'Association Test Flow',
            'cle_acces' => $cle->cle,
        ])->assertRedirect();

        $association = Association::withoutGlobalScopes()
            ->where('nom', 'Association Test Flow')
            ->firstOrFail();

        $this->assertSame('en_activite', $association->statut);
        $this->assertSame('utilise', $cle->fresh()->statut);
        $this->assertSame($association->id, $cle->fresh()->association_id);
        $this->assertFalse((bool) DB::table('statuts_membres')->where('association_id', $association->id)
            ->where('code_statut', 'statut_global_inactif_test')->value('actif'));
        $this->assertFalse((bool) DB::table('statuts_users')->where('association_id', $association->id)
            ->where('code_statut', 'statut_user_global_inactif_test')->value('actif'));
        $this->assertFalse((bool) DB::table('periodicites')->where('association_id', $association->id)
            ->where('code_periodicite', 'periodicite_globale_inactive_test')->value('actif'));
        $this->assertDatabaseMissing('roles', [
            'association_id' => $association->id,
            'nom' => 'administrateur',
        ]);
        $this->get(route('association.step2', $association))
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Landing/CreerAssociationStep2')
                ->missing('adminRole'));

        $abonnementActif = AssociationAbonnement::where('association_id', $association->id)
            ->where('statut', 'actif')
            ->first();

        $this->assertNotNull($abonnementActif);
        $this->assertSame($abonnement->id, $abonnementActif->abonnement_id);
    }

    public function test_le_retour_de_paiement_renvoie_vers_mon_abonnement_apres_reconnexion(): void
    {
        [$associationId, $user] = $this->userForRenewal();
        $subscription = $this->subscriptionReturn($associationId, $this->creerAbonnement()->id);

        $this->get(route('abonnements.retour', ['reference' => $subscription->reference_paiement]))
            ->assertRedirect(route('login'));

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'secret',
        ])->assertOk()
            ->assertJsonPath('redirect', route('abonnement.index'));
    }

    public function test_le_retour_de_paiement_conserve_mon_abonnement_apres_validation_mfa(): void
    {
        Notification::fake();
        [$associationId, $user] = $this->userForRenewal(mfaEnabled: true);
        $subscription = $this->subscriptionReturn($associationId, $this->creerAbonnement()->id);

        $this->get(route('abonnements.retour', ['reference' => $subscription->reference_paiement]))
            ->assertRedirect(route('login'));

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'secret',
        ])->assertOk()->assertJsonPath('mfa_required', true);

        $challenge = MfaLoginChallenge::firstOrFail();
        $challenge->update(['decision' => 'approved', 'decided_at' => now()]);

        $this->post('/mfa/complete')
            ->assertRedirect(route('abonnement.index'));
    }

    public function test_un_renouvellement_anticipe_commence_apres_la_fin_de_l_abonnement_actuel(): void
    {
        $abonnement = $this->creerAbonnement();
        $associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Renouvellement Anticipe',
            'statut' => 'en_activite',
        ]);
        $dateFinAncienne = today()->addDays(10);

        AssociationAbonnement::create([
            'association_id' => $associationId,
            'abonnement_id' => $abonnement->id,
            'date_debut' => today()->subMonths(3)->toDateString(),
            'date_fin' => $dateFinAncienne->toDateString(),
            'statut' => 'actif',
            'type_changement' => 'souscription',
        ]);
        $souscription = $this->souscriptionEnAttentePourAssociation($associationId, $abonnement->id);

        $this->post("/abonnements/simulate/{$souscription->reference_paiement}", ['decision' => 'accepte'])
            ->assertRedirect(route('abonnement.index'));

        $nouvelAbonnement = AssociationAbonnement::where('association_id', $associationId)
            ->where('statut', 'actif')
            ->firstOrFail();
        $dateDebutNouvelle = $dateFinAncienne->copy()->addDay();

        $this->assertSame($dateDebutNouvelle->toDateString(), $nouvelAbonnement->date_debut->toDateString());
        $this->assertSame(
            $dateDebutNouvelle->copy()->addMonths(3)->toDateString(),
            $nouvelAbonnement->date_fin->toDateString()
        );
    }

    public function test_un_renouvellement_apres_expiration_commence_a_la_date_de_validation(): void
    {
        $abonnement = $this->creerAbonnement();
        $associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Renouvellement Tardif',
            'statut' => 'suspendue',
        ]);

        AssociationAbonnement::create([
            'association_id' => $associationId,
            'abonnement_id' => $abonnement->id,
            'date_debut' => today()->subMonths(4)->toDateString(),
            'date_fin' => today()->subDays(5)->toDateString(),
            'statut' => 'actif',
            'type_changement' => 'souscription',
        ]);
        AuditLog::create([
            'association_id' => $associationId,
            'action' => 'suspension_abonnement',
            'model_type' => 'Association',
            'model_id' => $associationId,
            'nouvelles_valeurs' => ['statut' => 'suspendue', 'motif' => 'abonnement_expire'],
        ]);

        $souscription = $this->souscriptionEnAttentePourAssociation($associationId, $abonnement->id);

        $this->post("/abonnements/simulate/{$souscription->reference_paiement}", ['decision' => 'accepte'])
            ->assertRedirect(route('abonnement.index'));

        $nouvelAbonnement = AssociationAbonnement::where('association_id', $associationId)
            ->where('statut', 'actif')
            ->firstOrFail();

        $this->assertSame(today()->toDateString(), $nouvelAbonnement->date_debut->toDateString());
        $this->assertSame(today()->addMonths(3)->toDateString(), $nouvelAbonnement->date_fin->toDateString());
        $this->assertSame('en_activite', DB::table('associations')->where('id', $associationId)->value('statut'));
    }

    public function test_un_admin_peut_se_reconnecter_pour_renouveler_apres_suspension_pour_expiration(): void
    {
        Notification::fake();
        [$associationId, $user] = $this->userForRenewal(mfaEnabled: true);
        DB::table('associations')->where('id', $associationId)->update(['statut' => 'suspendue']);

        $abonnement = $this->creerAbonnement();
        AssociationAbonnement::create([
            'association_id' => $associationId,
            'abonnement_id' => $abonnement->id,
            'date_debut' => today()->subMonths(4)->toDateString(),
            'date_fin' => today()->subDays(5)->toDateString(),
            'statut' => 'expire',
            'type_changement' => 'souscription',
        ]);
        AuditLog::create([
            'association_id' => $associationId,
            'action' => 'suspension_abonnement',
            'model_type' => 'Association',
            'model_id' => $associationId,
            'nouvelles_valeurs' => ['statut' => 'suspendue', 'motif' => 'abonnement_expire'],
        ]);

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'secret',
        ])->assertOk()->assertJsonPath('mfa_required', true);

        MfaLoginChallenge::firstOrFail()->update(['decision' => 'approved', 'decided_at' => now()]);

        $this->post('/mfa/complete')
            ->assertRedirect(route('abonnement.index'));

        $this->get(route('abonnement.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Abonnement/Index'));
    }

    public function test_expiration_bloque_la_connexion_ordinaire_et_une_session_deja_ouverte(): void
    {
        [$associationId, $user] = $this->userForRenewal();
        $this->grantPermission($user, 'voir_abonnement');
        $abonnement = $this->creerAbonnement();
        $this->createExpiredSubscription($associationId, $abonnement->id);

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'secret',
        ])->assertForbidden();

        $this->actingAs($user, 'web')
            ->get(route('cycles.index'))
            ->assertRedirect(route('login'));
        $this->assertGuest('web');
    }

    public function test_un_membre_ne_peut_pas_se_connecter_apres_expiration(): void
    {
        [$associationId] = $this->userForRenewal();
        $abonnement = $this->creerAbonnement();
        $this->createExpiredSubscription($associationId, $abonnement->id);
        $memberId = DB::table('members')->insertGetId([
            'association_id' => $associationId,
            'nom' => 'Membre',
            'prenom' => 'Test',
            'telephone' => '0700000011',
            'email' => 'membre@example.test',
            'adresse' => 'Adresse de test',
            'date_adhesion' => today()->toDateString(),
            'statut' => 'actif',
        ]);
        $account = MemberAccount::create([
            'member_id' => $memberId,
            'login' => 'membre@example.test',
            'password' => 'secret',
            'actif' => true,
        ]);

        $this->postJson('/login', [
            'email' => $account->login,
            'password' => 'secret',
        ])->assertForbidden();

        $this->actingAs($account, 'member')
            ->get(route('membre.dashboard'))
            ->assertRedirect(route('login'));
        $this->assertGuest('member');
    }

    public function test_la_permission_de_renouvellement_garde_la_mfa_et_limite_la_session_a_l_abonnement(): void
    {
        Notification::fake();
        [$associationId, $user] = $this->userForRenewal(mfaEnabled: true, roleName: 'responsable_operations');
        $this->grantPermission($user, 'renouveler_abonnement');
        $this->createExpiredSubscription($associationId, $this->creerAbonnement()->id);

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'secret',
        ])->assertOk()->assertJsonPath('mfa_required', true);

        MfaLoginChallenge::firstOrFail()->update(['decision' => 'approved', 'decided_at' => now()]);
        $this->post('/mfa/complete')->assertRedirect(route('abonnement.index'));

        $this->get(route('abonnement.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Abonnement/Index')
                ->where('canRenew', true));

        $this->get(route('cycles.index'))->assertRedirect(route('abonnement.index'));
    }

    public function test_une_requete_api_deja_authentifiee_est_bloquee_apres_expiration(): void
    {
        [$associationId, $user] = $this->userForRenewal();
        $this->grantPermission($user, 'renouveler_abonnement');
        $this->createExpiredSubscription($associationId, $this->creerAbonnement()->id);
        $this->actingAs($user, 'sanctum');

        $this->putJson('/api/update', [])
            ->assertForbidden()
            ->assertJsonPath('redirect', route('abonnement.index'));
    }

    public function test_une_initiation_de_paiement_ne_reactive_pas_l_association_avant_validation(): void
    {
        [$associationId, $user] = $this->userForRenewal();
        DB::table('associations')->where('id', $associationId)->update(['statut' => 'suspendue']);
        $abonnement = $this->creerAbonnement();
        $this->createExpiredSubscription($associationId, $abonnement->id, 'expire');
        $this->recordExpirationSuspension($associationId);
        $this->grantPermission($user, 'renouveler_abonnement');
        $this->actingAs($user, 'web');

        $response = $this->postJson(route('abonnement.souscrire'), [
            'abonnement_id' => $abonnement->id,
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertSame('suspendue', DB::table('associations')->where('id', $associationId)->value('statut'));

        $reference = $response->json('reference');
        $this->assertNotEmpty($reference);
        $this->assertSame(
            'en_attente',
            SouscriptionAbonnement::where('reference_paiement', $reference)->value('statut')
        );
        $this->post("/abonnements/simulate/{$reference}", ['decision' => 'accepte'])
            ->assertRedirect(route('abonnement.index'));

        $this->assertSame('en_activite', DB::table('associations')->where('id', $associationId)->value('statut'));
    }

    public function test_un_paiement_valide_ne_reactive_pas_une_suspension_manuelle_ou_un_blocage_de_souscription(): void
    {
        $abonnement = $this->creerAbonnement();
        $suspensions = [
            [
                'action' => 'changement_statut_association',
                'nouvelles_valeurs' => ['statut' => 'suspendue'],
            ],
            [
                'action' => 'suspension_association_souscription',
                'nouvelles_valeurs' => ['statut' => 'suspendue', 'motif' => 'souscription_bloquee'],
            ],
        ];

        foreach ($suspensions as $index => $suspension) {
            $associationId = DB::table('associations')->insertGetId([
                'nom' => 'Association Suspendue '.$index,
                'statut' => 'suspendue',
            ]);
            $this->createExpiredSubscription($associationId, $abonnement->id, 'expire');
            AuditLog::create([
                'association_id' => $associationId,
                'action' => $suspension['action'],
                'model_type' => 'Association',
                'model_id' => $associationId,
                'nouvelles_valeurs' => $suspension['nouvelles_valeurs'],
            ]);
            $souscription = $this->souscriptionEnAttentePourAssociation($associationId, $abonnement->id);

            $this->post("/abonnements/simulate/{$souscription->reference_paiement}", ['decision' => 'accepte'])
                ->assertRedirect(route('abonnement.index'));

            $this->assertSame('suspendue', DB::table('associations')->where('id', $associationId)->value('statut'));
        }
    }

    public function test_une_suspension_administrative_ne_permet_pas_de_contourner_le_blocage(): void
    {
        [$associationId, $user] = $this->userForRenewal();
        DB::table('associations')->where('id', $associationId)->update(['statut' => 'suspendue']);
        AuditLog::create([
            'association_id' => $associationId,
            'action' => 'changement_statut_association',
            'model_type' => 'Association',
            'model_id' => $associationId,
            'anciennes_valeurs' => ['statut' => 'en_activite'],
            'nouvelles_valeurs' => ['statut' => 'suspendue'],
        ]);

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'secret',
        ])->assertForbidden();
    }

    public function test_voir_abonnement_ne_donne_pas_le_droit_de_renouveler_ou_changer_de_formule(): void
    {
        [$associationId, $user] = $this->userForRenewal();
        $abonnement = $this->creerAbonnement();
        $permissions = DB::table('permissions')
            ->whereNull('association_id')
            ->whereIn('nom', ['voir_abonnement', 'renouveler_abonnement'])
            ->pluck('id', 'nom');

        $this->assertSame('abonnements', DB::table('permissions')
            ->where('nom', 'voir_abonnement')
            ->whereNull('association_id')
            ->value('groupe'));
        $this->assertSame('abonnements', DB::table('permissions')
            ->where('nom', 'renouveler_abonnement')
            ->whereNull('association_id')
            ->value('groupe'));

        $this->actingAs($user, 'web')
            ->get(route('abonnement.index'))
            ->assertForbidden();

        DB::table('roles_permissions')->insert([
            'role_id' => $user->role_id,
            'permission_id' => $permissions['voir_abonnement'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user, 'web')
            ->get(route('abonnement.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Abonnement/Index')
                ->where('canRenew', false));

        $this->actingAs($user, 'web')
            ->postJson(route('abonnement.souscrire'), ['abonnement_id' => $abonnement->id])
            ->assertForbidden();

        DB::table('roles_permissions')->insert([
            'role_id' => $user->role_id,
            'permission_id' => $permissions['renouveler_abonnement'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user, 'web')
            ->get(route('abonnement.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Abonnement/Index')
                ->where('canRenew', true));

        $this->actingAs($user, 'web')
            ->postJson(route('abonnement.souscrire'), ['abonnement_id' => $abonnement->id])
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    private function souscriptionEnAttentePourAssociation(int $associationId, int $abonnementId): SouscriptionAbonnement
    {
        return SouscriptionAbonnement::create([
            'abonnement_id' => $abonnementId,
            'association_id' => $associationId,
            'nom' => 'Admin',
            'prenom' => 'Test',
            'email' => 'renouvellement@example.test',
            'telephone' => '0700000000',
            'montant_paye' => 0,
            'reference_paiement' => 'ASA_TEST_'.uniqid(),
            'statut' => 'en_attente',
            'date_souscription' => now(),
        ]);
    }
}
