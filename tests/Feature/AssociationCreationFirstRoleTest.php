<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Abonnement\Models\Abonnement;
use Modules\Association\Models\Association;
use Modules\Association\Models\CleAcces;
use Modules\Association\Models\MoyenPaiement;
use Modules\Association\Models\Role;
use Tests\TestCase;

class AssociationCreationFirstRoleTest extends TestCase
{
    use RefreshDatabase;

    private function legacyAdministrateurRole(): Role
    {
        return Role::withoutEvents(fn () => Role::create([
            'association_id' => null,
            'nom' => 'administrateur',
            'description' => 'Ancien administrateur d’association',
            'statut' => true,
            'est_defaut' => true,
        ]));
    }

    private function superAdmin(): Users
    {
        return Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Admin Création',
            'email' => 'super.creation@example.test',
            'password' => bcrypt('Secret123!'),
            'role' => 'super_admin',
        ]);
    }

    public function test_le_premier_role_associe_a_une_nouvelle_association_est_toujours_gestionnaire(): void
    {
        $legacy = $this->legacyAdministrateurRole();
        $gestionnaire = Role::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('nom', 'gestionnaire')
            ->firstOrFail();

        $this->assertSame($gestionnaire->id, Role::premierRoleAssociation()?->id);
        $this->assertNotSame($legacy->id, Role::premierRoleAssociation()?->id);

        $association = Association::create([
            'nom' => 'Association Formulaire Admin',
            'statut' => 'en_activite',
        ]);

        $registrationSession = [
            'association_registration_id' => $association->id,
            'association_registration_expires_at' => now()->addHours(2)->timestamp,
        ];

        $this->withSession($registrationSession)
            ->get(route('association.step2', $association))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Landing/CreerAssociationStep2')
                ->where('adminRole.id', $gestionnaire->id)
                ->where('adminRole.nom', 'gestionnaire'));

        Notification::fake();
        $this->withSession($registrationSession)
            ->post('/creer-association/'.$association->id.'/administrateur', [
                'name' => 'Premier Gestionnaire',
                'email' => 'premier.gestionnaire@example.test',
            ])->assertRedirect();

        $created = Users::withoutGlobalScopes()->where('email', 'premier.gestionnaire@example.test')->firstOrFail();
        $this->assertSame($gestionnaire->id, $created->role_id);
        $this->assertSame('gestionnaire', $created->role);
        $this->assertSame($association->id, $created->association_id);
        $this->assertTrue($created->isGestionnaire());
    }

    public function test_le_formulaire_superadmin_conserve_les_champs_et_creer_le_gestionnaire(): void
    {
        Notification::fake();
        $legacy = $this->legacyAdministrateurRole();
        $super = $this->superAdmin();
        $gestionnaire = Role::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('nom', 'gestionnaire')
            ->firstOrFail();

        $abonnement = Abonnement::create([
            'nom' => 'Formule Création',
            'description' => 'Formule de test',
            'montant' => 10000,
            'duree_mois' => 3,
            'frais_gestion_cycle' => 500,
            'statut' => 'actif',
        ]);
        $moyen = MoyenPaiement::withoutGlobalScopes()
            ->where('code_paiement', 'ESPECES')
            ->firstOrFail();
        CleAcces::create(['cle' => 'CLE-CREATION-1', 'statut' => 'non_utilise']);

        $this->actingAs($super, 'web')->get('/super-admin/associations/creer')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SuperAdmin/Associations/Creer')
                ->has('abonnements')
                ->has('moyensPaiement')
                ->where('adminRole.id', $gestionnaire->id)
                ->where('adminRole.nom', 'gestionnaire'));

        $this->actingAs($super, 'web')->post('/super-admin/associations/creer', [
            'abonnement_id' => $abonnement->id,
            'moyen_paiement_id' => $moyen->id,
            'souscripteur_nom' => 'Kouamé',
            'souscripteur_prenom' => 'N’Guessan',
            'souscripteur_email' => 'souscripteur@example.test',
            'souscripteur_telephone' => '0700000000',
            'association_nom' => 'Association Super Admin',
            'association_adresse' => 'Abidjan',
            'association_moyen_paiement' => 'Espèces',
            'admin_nom' => 'Gestionnaire Principal',
            'admin_email' => 'gestionnaire.principal@example.test',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $association = Association::withoutGlobalScopes()
            ->where('nom', 'Association Super Admin')
            ->firstOrFail();
        $created = Users::withoutGlobalScopes()->where('email', 'gestionnaire.principal@example.test')->firstOrFail();

        $this->assertSame($gestionnaire->id, $created->role_id);
        $this->assertSame('gestionnaire', $created->role);
        $this->assertNotSame($legacy->id, $created->role_id);
        $this->assertSame($association->id, $created->association_id);
        $this->assertTrue($created->isGestionnaire());
    }

    public function test_le_gestionnaire_cree_en_premier_peut_administrer_les_permissions_de_son_association(): void
    {
        $association = Association::create([
            'nom' => 'Association Permissions Locales',
            'statut' => 'en_activite',
        ]);
        $gestionnaireRole = Role::withoutGlobalScopes()->whereNull('association_id')->where('nom', 'gestionnaire')->firstOrFail();
        $gestionnaire = Users::create([
            'association_id' => $association->id,
            'role_id' => $gestionnaireRole->id,
            'name' => 'Gestionnaire Local',
            'email' => 'gestionnaire.permissions@example.test',
            'password' => bcrypt('Secret123!'),
            'role' => 'gestionnaire',
        ]);

        $this->actingAs($gestionnaire, 'web')->get('/administration')->assertOk();
    }

    public function test_la_liste_des_roles_globaux_place_gestionnaire_en_tete_meme_avec_un_ancien_administrateur(): void
    {
        $this->legacyAdministrateurRole();
        $super = $this->superAdmin();

        $this->actingAs($super, 'web')->get('/super-admin/roles')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SuperAdmin/Roles/Index')
                ->where('roles.0.nom', 'gestionnaire'));
    }
}
