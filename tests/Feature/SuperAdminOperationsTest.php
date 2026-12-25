<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Abonnement\Models\Abonnement;
use Modules\Abonnement\Models\SouscriptionAbonnement;
use Modules\Association\Models\Association;
use Tests\TestCase;

class SuperAdminOperationsTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): Users
    {
        return Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Administrateur',
            'email' => 'super-admin-operations@example.test',
            'password' => bcrypt('secret'),
            'role' => 'super_admin',
        ]);
    }

    public function test_la_page_des_notifications_superadmin_est_accessible_et_protegee(): void
    {
        $this->actingAs($this->superAdmin(), 'web')
            ->get('/super-admin/notifications')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Notifications/Index')
                ->has('notifications.data'));

        $association = Association::create([
            'nom' => 'Association non autorisée',
            'statut' => 'en_activite',
        ]);
        $associationUser = Users::create([
            'association_id' => $association->id,
            'name' => 'Utilisateur association',
            'email' => 'association-notifications@example.test',
            'password' => bcrypt('secret'),
            'role' => 'responsable_operations',
        ]);

        $this->actingAs($associationUser, 'web')
            ->get('/super-admin/notifications')
            ->assertForbidden();
    }

    public function test_bloquer_une_souscription_met_a_jour_son_statut_et_suspend_lassociation_liee(): void
    {
        $superAdmin = $this->superAdmin();
        $abonnement = Abonnement::create([
            'nom' => 'Formule de test',
            'montant' => 10000,
            'duree_mois' => 3,
            'frais_gestion_cycle' => 500,
            'statut' => 'actif',
        ]);
        $association = Association::create([
            'nom' => 'Association liée à la souscription',
            'statut' => 'en_activite',
        ]);
        $souscription = SouscriptionAbonnement::create([
            'abonnement_id' => $abonnement->id,
            'association_id' => $association->id,
            'nom' => 'Test',
            'prenom' => 'Admin',
            'email' => 'souscription-bloquee@example.test',
            'telephone' => '0102030405',
            'montant_paye' => 10000,
            'reference_paiement' => 'TEST-BLOCAGE-001',
            'statut' => 'paye',
            'date_souscription' => now(),
        ]);

        $this->actingAs($superAdmin, 'web')
            ->post("/super-admin/souscriptions/{$souscription->id}/bloquer")
            ->assertRedirect()
            ->assertSessionHas('success', "Souscription bloquée. L'association liée (si elle existe) est suspendue : ses utilisateurs et membres ne pourront plus se connecter.");

        $this->assertDatabaseHas('souscriptions_abonnement', [
            'id' => $souscription->id,
            'statut' => 'annule',
        ]);
        $this->assertDatabaseHas('associations', [
            'id' => $association->id,
            'statut' => 'suspendue',
        ]);
    }
}
