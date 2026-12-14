<?php

namespace Tests\Feature;

use App\Auth\AssociationAwareUserProvider;
use App\Models\Users;
use App\Notifications\DemandeAssistanceNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Modules\Association\Models\AutorisationAssistance;
use Modules\Association\Models\DemandeAssistance;
use Modules\Association\Models\ParametrePlateforme;
use Tests\TestCase;

class AssistanceModeTest extends TestCase
{
    use RefreshDatabase;

    private int $associationA;

    private int $associationB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->associationA = DB::table('associations')->insertGetId([
            'nom' => 'Association Assistée A',
            'statut' => 'en_activite',
        ]);

        $this->associationB = DB::table('associations')->insertGetId([
            'nom' => 'Association Non Assistée B',
            'statut' => 'en_activite',
        ]);
    }

    private function superAdmin(): Users
    {
        return Users::create([
            'association_id' => null,
            'name' => 'Super Administrateur',
            'email' => 'super-admin-assistance@example.test',
            'password' => bcrypt('secret'),
            'role' => 'super_admin',
        ]);
    }

    private function associationAdmin(int $associationId): Users
    {
        return Users::create([
            'association_id' => $associationId,
            'name' => 'Administrateur Association',
            'email' => 'admin-'.$associationId.'@example.test',
            'password' => bcrypt('secret'),
            'role' => 'administrateur',
        ]);
    }

    /**
     * Envoie une demande via l'endpoint Super Admin et renvoie la demande créée.
     */
    private function demander(Users $superAdmin, int $associationId, string $type = 'lecture_seule'): DemandeAssistance
    {
        $this->actingAs($superAdmin, 'web')
            ->post("/super-admin/assistance/{$associationId}/demander", [
                'motif' => 'Audit comptable de fin de cycle',
                'type_assistance' => $type,
            ])
            ->assertRedirect();

        return DemandeAssistance::withoutGlobalScopes()
            ->where('association_id', $associationId)
            ->where('super_admin_id', $superAdmin->id)
            ->latest('id')
            ->firstOrFail();
    }

    private function accepter(Users $admin, DemandeAssistance $demande, ?string $type = null): AutorisationAssistance
    {
        $this->actingAs($admin, 'web')
            ->post("/administration/assistance/{$demande->id}/repondre", [
                'decision' => 'accepter',
            ])
            ->assertRedirect();

        return AutorisationAssistance::withoutGlobalScopes()
            ->where('demande_assistance_id', $demande->id)
            ->firstOrFail();
    }

    private function entrer(Users $superAdmin, AutorisationAssistance $autorisation): void
    {
        $this->actingAs($superAdmin, 'web')
            ->post("/super-admin/assistance/autorisations/{$autorisation->id}/entrer")
            ->assertRedirect('/dashboard')
            ->assertSessionHas('assistance_association_id', $autorisation->association_id)
            ->assertSessionHas('assistance_autorisation_id', $autorisation->id)
            ->assertSessionHas('assistance_type', $autorisation->type_assistance);
    }

    public function test_un_super_admin_hors_assistance_est_bloque_sur_les_operations_d_association(): void
    {
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin, 'web')
            ->get('/administration/roles')
            ->assertForbidden();

        $this->actingAs($superAdmin, 'web')
            ->get('/dashboard')
            ->assertForbidden();
    }

    public function test_un_administrateur_d_association_n_a_pas_besoin_du_mode_assistance(): void
    {
        $admin = $this->associationAdmin($this->associationA);

        $this->actingAs($admin, 'web')
            ->get('/administration/roles')
            ->assertSuccessful();
    }

    public function test_une_demande_d_assistance_notifie_l_association_sans_ouvrir_d_acces(): void
    {
        NotificationFacade::fake();

        $superAdmin = $this->superAdmin();
        $admin = $this->associationAdmin($this->associationA);

        $demande = $this->demander($superAdmin, $this->associationA, 'lecture_seule');

        $this->assertDatabaseHas('demandes_assistance', [
            'id' => $demande->id,
            'association_id' => $this->associationA,
            'super_admin_id' => $superAdmin->id,
            'statut' => DemandeAssistance::STATUT_EN_ATTENTE,
            'type_assistance' => 'lecture_seule',
        ]);

        // Notification applicative pour l'administrateur principal.
        $this->assertDatabaseHas('notifications', [
            'association_id' => $this->associationA,
            'user_id' => $admin->id,
            'type' => 'demande_assistance_creee',
        ]);

        // Email envoyé à l'administrateur principal.
        NotificationFacade::assertSentTo($admin, DemandeAssistanceNotification::class);

        // Aucune autorisation n'est créée et l'accès reste bloqué.
        $this->assertDatabaseCount('autorisations_assistance', 0);

        $this->actingAs($superAdmin, 'web')
            ->get('/administration/roles')
            ->assertForbidden();
    }

    public function test_l_acceptation_cree_une_autorisation_temporaire_et_notifie_le_super_admin(): void
    {
        NotificationFacade::fake();

        $superAdmin = $this->superAdmin();
        $admin = $this->associationAdmin($this->associationA);

        ParametrePlateforme::definir(ParametrePlateforme::DUREE_ASSISTANCE_CLE, 48);

        $demande = $this->demander($superAdmin, $this->associationA, 'complete');
        $autorisation = $this->accepter($admin, $demande);

        $this->assertDatabaseHas('demandes_assistance', [
            'id' => $demande->id,
            'statut' => DemandeAssistance::STATUT_ACCEPTEE,
        ]);

        $this->assertSame(AutorisationAssistance::STATUT_ACTIVE, $autorisation->statut);
        $this->assertSame('complete', $autorisation->type_assistance);
        $this->assertSame($this->associationA, (int) $autorisation->association_id);
        $this->assertSame($superAdmin->id, (int) $autorisation->super_admin_id);
        $this->assertNotNull($autorisation->date_expiration);
        $this->assertSame(
            48,
            (int) round($autorisation->date_autorisation->diffInHours($autorisation->date_expiration)),
        );

        $this->assertDatabaseHas('notifications', [
            'user_id' => $superAdmin->id,
            'type' => 'demande_assistance_acceptee',
        ]);
    }

    public function test_le_refus_ne_cree_aucune_autorisation_et_notifie_le_super_admin(): void
    {
        NotificationFacade::fake();

        $superAdmin = $this->superAdmin();
        $admin = $this->associationAdmin($this->associationA);

        $demande = $this->demander($superAdmin, $this->associationA, 'lecture_seule');

        $this->actingAs($admin, 'web')
            ->post("/administration/assistance/{$demande->id}/repondre", [
                'decision' => 'refuser',
                'commentaire' => 'Nous préférons gérer en interne.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('demandes_assistance', [
            'id' => $demande->id,
            'statut' => DemandeAssistance::STATUT_REFUSEE,
        ]);
        $this->assertDatabaseCount('autorisations_assistance', 0);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $superAdmin->id,
            'type' => 'demande_assistance_refusee',
        ]);

        $this->actingAs($superAdmin, 'web')
            ->get('/administration/roles')
            ->assertForbidden();
    }

    public function test_entrer_en_assistance_apres_acceptation_conserve_la_session_courante(): void
    {
        NotificationFacade::fake();

        $superAdmin = $this->superAdmin();
        $admin = $this->associationAdmin($this->associationA);

        $demande = $this->demander($superAdmin, $this->associationA);
        $autorisation = $this->accepter($admin, $demande);

        $this->entrer($superAdmin, $autorisation);

        // Aucune redirection vers la page de connexion : la session est conservée.
        $this->actingAs($superAdmin, 'web')
            ->get('/administration/roles')
            ->assertSuccessful();

        $this->assertDatabaseHas('audit_logs', [
            'association_id' => $this->associationA,
            'user_id' => $superAdmin->id,
            'action' => 'assistance_entrer',
        ]);
    }

    public function test_l_entree_en_assistance_ouvre_le_tableau_de_bord_de_l_association(): void
    {
        NotificationFacade::fake();

        $superAdmin = $this->superAdmin();
        $admin = $this->associationAdmin($this->associationA);

        $demande = $this->demander($superAdmin, $this->associationA);
        $autorisation = $this->accepter($admin, $demande);
        $this->entrer($superAdmin, $autorisation);

        // Le tableau de bord de l'association assistée doit s'afficher,
        // et non renvoyer vers la page d'accueil de la plateforme.
        $this->actingAs($superAdmin, 'web')
            ->get('/dashboard')
            ->assertSuccessful()
            ->assertInertia(fn ($page) => $page->component('Dashboard'));
    }

    public function test_le_mode_lecture_seule_bloque_les_ecritures_mais_autorise_la_consultation(): void
    {
        NotificationFacade::fake();

        $superAdmin = $this->superAdmin();
        $admin = $this->associationAdmin($this->associationA);

        $demande = $this->demander($superAdmin, $this->associationA, 'lecture_seule');
        $autorisation = $this->accepter($admin, $demande);
        $this->entrer($superAdmin, $autorisation);

        // Consultation autorisée.
        $this->actingAs($superAdmin, 'web')
            ->get('/administration/roles')
            ->assertSuccessful();

        // Écriture interdite en lecture seule.
        $this->actingAs($superAdmin, 'web')
            ->post('/administration/statuts-membres', [
                'code_statut' => 'en_attente_test',
                'description_statut' => 'Statut créé en mode assistance',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('statuts_membres', [
            'association_id' => $this->associationA,
            'code_statut' => 'en_attente_test',
        ]);
    }

    public function test_le_mode_assistance_complete_autorise_les_ecritures_et_les_audite(): void
    {
        NotificationFacade::fake();

        $superAdmin = $this->superAdmin();
        $admin = $this->associationAdmin($this->associationA);

        $demande = $this->demander($superAdmin, $this->associationA, 'complete');
        $autorisation = $this->accepter($admin, $demande);
        $this->entrer($superAdmin, $autorisation);

        $this->actingAs($superAdmin, 'web')
            ->post('/administration/statuts-membres', [
                'code_statut' => 'en_attente_test',
                'description_statut' => 'Statut créé en mode assistance complète',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('statuts_membres', [
            'association_id' => $this->associationA,
            'code_statut' => 'en_attente_test',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'association_id' => $this->associationA,
            'user_id' => $superAdmin->id,
            'action' => 'action_assistance',
        ]);

        // Les modifications métier réalisées en assistance sont attribuées
        // au Super Administrateur, jamais à un utilisateur de l'association.
        $this->assertDatabaseHas('audit_logs', [
            'association_id' => $this->associationA,
            'user_id' => $superAdmin->id,
            'action' => 'creation_statut_membre',
        ]);
    }

    public function test_le_super_admin_peut_quitter_le_mode_assistance(): void
    {
        NotificationFacade::fake();

        $superAdmin = $this->superAdmin();
        $admin = $this->associationAdmin($this->associationA);

        $demande = $this->demander($superAdmin, $this->associationA, 'complete');
        $autorisation = $this->accepter($admin, $demande);
        $this->entrer($superAdmin, $autorisation);

        // Une écriture est possible pendant l'assistance…
        $this->actingAs($superAdmin, 'web')
            ->get('/administration/roles')
            ->assertSuccessful();

        // …puis la sortie est explicite et fonctionnelle.
        $this->actingAs($superAdmin, 'web')
            ->post('/super-admin/assistance/quitter')
            ->assertRedirect('/super-admin/assistance')
            ->assertSessionHas('success', fn ($message) => str_contains($message, "nouvelle demande d'assistance"))
            ->assertSessionMissing('assistance_association_id')
            ->assertSessionMissing('assistance_autorisation_id');

        // L'accès aux données de l'association est de nouveau bloqué.
        $this->actingAs($superAdmin, 'web')
            ->get('/administration/roles')
            ->assertForbidden();

        // La sortie consomme l'autorisation : elle n'est plus réutilisable.
        $this->assertDatabaseHas('autorisations_assistance', [
            'id' => $autorisation->id,
            'statut' => AutorisationAssistance::STATUT_TERMINEE,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'association_id' => $this->associationA,
            'user_id' => $superAdmin->id,
            'action' => 'assistance_quitter',
        ]);
    }

    public function test_une_autorisation_terminee_ne_permet_plus_de_rentrer_en_assistance(): void
    {
        NotificationFacade::fake();

        $superAdmin = $this->superAdmin();
        $admin = $this->associationAdmin($this->associationA);

        $demande = $this->demander($superAdmin, $this->associationA, 'complete');
        $autorisation = $this->accepter($admin, $demande);
        $this->entrer($superAdmin, $autorisation);

        $this->actingAs($superAdmin, 'web')
            ->post('/super-admin/assistance/quitter')
            ->assertRedirect('/super-admin/assistance');

        // Toute nouvelle tentative avec la même autorisation est refusée.
        $this->actingAs($superAdmin, 'web')
            ->post("/super-admin/assistance/autorisations/{$autorisation->id}/entrer")
            ->assertRedirect('/super-admin/assistance')
            ->assertSessionHas('error')
            ->assertSessionMissing('assistance_association_id')
            ->assertSessionMissing('assistance_autorisation_id');

        // L'accès reste bloqué.
        $this->actingAs($superAdmin, 'web')
            ->get('/administration/roles')
            ->assertForbidden();
    }

    public function test_une_autorisation_expiree_bloque_l_acces(): void
    {
        $superAdmin = $this->superAdmin();

        $autorisation = AutorisationAssistance::withoutGlobalScopes()->create([
            'association_id' => $this->associationA,
            'super_admin_id' => $superAdmin->id,
            'type_assistance' => 'complete',
            'date_autorisation' => now()->subHours(48),
            'date_expiration' => now()->subHour(),
            'statut' => AutorisationAssistance::STATUT_ACTIVE,
        ]);

        $this->actingAs($superAdmin, 'web')
            ->withSession([
                'assistance_association_id' => $this->associationA,
                'assistance_autorisation_id' => $autorisation->id,
                'assistance_type' => 'complete',
            ])
            ->get('/administration/roles')
            ->assertForbidden();

        $this->assertDatabaseHas('autorisations_assistance', [
            'id' => $autorisation->id,
            'statut' => AutorisationAssistance::STATUT_EXPIREE,
        ]);
    }

    public function test_la_commande_expire_les_autorisations_et_notifie_les_parties(): void
    {
        $superAdmin = $this->superAdmin();

        $autorisation = AutorisationAssistance::withoutGlobalScopes()->create([
            'association_id' => $this->associationA,
            'super_admin_id' => $superAdmin->id,
            'type_assistance' => 'lecture_seule',
            'date_autorisation' => now()->subHours(30),
            'date_expiration' => now()->subMinutes(5),
            'statut' => AutorisationAssistance::STATUT_ACTIVE,
        ]);

        $this->artisan('assistance:expire')->assertExitCode(0);

        $this->assertDatabaseHas('autorisations_assistance', [
            'id' => $autorisation->id,
            'statut' => AutorisationAssistance::STATUT_EXPIREE,
        ]);

        $this->assertDatabaseHas('notifications', [
            'association_id' => $this->associationA,
            'type' => 'assistance_expiration',
        ]);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $superAdmin->id,
            'type' => 'assistance_expiration',
        ]);
    }

    /**
     * Le rechargement de la session du Super Administrateur ne doit pas être
     * filtré par l'association assistée (association_id null côté utilisateur).
     */
    public function test_le_fournisseur_d_authentification_ignore_le_filtre_d_association(): void
    {
        $this->assertSame('eloquent-association-aware', config('auth.providers.users.driver'));

        $provider = new AssociationAwareUserProvider(app('hash'), Users::class);
        $method = new \ReflectionMethod($provider, 'newModelQuery');
        $query = $method->invoke($provider);

        $this->assertContains('association_filter', $query->removedScopes());
        $this->assertNotContains('association_filter', Users::query()->removedScopes());
    }

    public function test_quitter_le_mode_assistance_est_journalise_et_reactive_le_blocage(): void
    {
        NotificationFacade::fake();

        $superAdmin = $this->superAdmin();
        $admin = $this->associationAdmin($this->associationA);

        $demande = $this->demander($superAdmin, $this->associationA);
        $autorisation = $this->accepter($admin, $demande);
        $this->entrer($superAdmin, $autorisation);

        $this->actingAs($superAdmin, 'web')
            ->post('/super-admin/assistance/quitter')
            ->assertRedirect('/super-admin/assistance')
            ->assertSessionMissing('assistance_association_id')
            ->assertSessionMissing('assistance_autorisation_id');

        $this->assertDatabaseHas('audit_logs', [
            'association_id' => $this->associationA,
            'user_id' => $superAdmin->id,
            'action' => 'assistance_quitter',
        ]);

        $this->actingAs($superAdmin, 'web')
            ->get('/administration/roles')
            ->assertForbidden();
    }
}
