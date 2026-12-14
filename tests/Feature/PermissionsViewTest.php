<?php

namespace Tests\Feature;

use App\Models\Users;
use App\Support\AccountStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Cycle\Models\Cycle;
use Modules\Members\Models\members;
use Tests\TestCase;

class PermissionsViewTest extends TestCase
{
    use RefreshDatabase;

    private int $associationId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Auditeur',
            'statut' => 'en_activite',
        ]);
    }

    private function createUserWithRole(string $roleName, array $permissionNames): Users
    {
        $roleId = DB::table('roles')->insertGetId([
            'association_id' => $this->associationId,
            'nom' => $roleName,
            'statut' => true,
            'est_defaut' => false,
        ]);

        foreach ($permissionNames as $permissionName) {
            $permissionId = (int) DB::table('permissions')
                ->whereNull('association_id')
                ->where('nom', $permissionName)
                ->value('id');

            if ($permissionId) {
                DB::table('roles_permissions')->insert([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }

        return Users::create([
            'association_id' => $this->associationId,
            'role_id' => $roleId,
            'name' => ucfirst($roleName),
            'email' => $roleName.'@example.test',
            'password' => bcrypt('secret'),
            'role' => $roleName,
        ]);
    }

    public function test_un_auditeur_sans_droit_cycle_n_accede_pas_aux_cycles_ni_au_tableau(): void
    {
        $auditeur = $this->createUserWithRole('auditeur', ['voir_membres', 'voir_cotisations']);

        $cycleId = Cycle::create([
            'association_id' => $this->associationId,
            'libelle' => 'Cycle auditeur',
            'montant_cotisation' => 10000,
            'periodicite' => 'mensuelle',
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-12-31',
            'statut' => 'actif',
            'createur_id' => $auditeur->id,
        ])->id;

        $this->actingAs($auditeur, 'web')->get('/dashboard')->assertForbidden();
        $this->actingAs($auditeur, 'web')->get('/cycles')->assertForbidden();
        $this->actingAs($auditeur, 'web')->get("/cycles/{$cycleId}/tableau")->assertForbidden();

        // Il conserve l'accès aux écrans qu'il peut consulter.
        $this->actingAs($auditeur, 'web')->get('/membres')->assertSuccessful();

        $this->assertSame('/membres', $auditeur->homePath());
    }

    public function test_un_role_ayant_voir_cycles_accede_au_tableau_de_bord(): void
    {
        $gestionnaire = $this->createUserWithRole('gestionnaire', ['voir_cycles', 'voir_membres']);

        $this->actingAs($gestionnaire, 'web')->get('/dashboard')->assertSuccessful();
        $this->assertSame('/dashboard', $gestionnaire->homePath());
    }

    public function test_la_page_roles_s_affiche_pour_l_administrateur_de_l_association(): void
    {
        $admin = $this->createUserWithRole('administrateur', []);

        $this->actingAs($admin, 'web')->get('/administration/roles')->assertSuccessful();
    }

    public function test_la_page_de_permissions_individuelles_expose_les_droits_du_role(): void
    {
        $admin = $this->createUserWithRole('administrateur', []);
        $gestionnaire = $this->createUserWithRole('gestionnaire', ['voir_membres']);

        $permissionId = (int) DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'voir_membres')
            ->value('id');

        $this->actingAs($admin, 'web')
            ->get("/administration/utilisateurs/{$gestionnaire->id}/permissions")
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Administration/UserPermissions/Show')
                ->where('roleHasAllPermissions', false)
                ->where('rolePermissionIds', [$permissionId])
            );
    }

    public function test_la_page_de_profil_des_comptes_plateforme_utilise_toujours_le_modele_commun(): void
    {
        $admin = $this->createUserWithRole('administrateur', []);

        $this->actingAs($admin, 'web')
            ->get('/profil')
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profil/Index')
                ->where('profil.email', $admin->email)
            );
    }

    public function test_la_page_roles_est_refusee_sans_la_permission_voir_roles(): void
    {
        $auditeur = $this->createUserWithRole('auditeur', ['voir_membres']);

        $this->actingAs($auditeur, 'web')->get('/administration/roles')->assertForbidden();
    }

    public function test_un_role_suspendu_ne_peut_plus_acceder_a_l_application(): void
    {
        $gestionnaire = $this->createUserWithRole('gestionnaire', ['voir_membres', 'voir_cycles']);

        // Suspendre le rôle dynamique.
        DB::table('roles')->where('id', $gestionnaire->role_id)->update(['statut' => false]);
        $gestionnaire->refresh();

        $this->assertFalse(AccountStatus::isRoleAllowed($gestionnaire));
        $this->actingAs($gestionnaire, 'web')->get('/membres')->assertRedirect('/login');
    }

    public function test_le_statut_d_un_membre_se_change_avec_la_permission_modifier_membre(): void
    {
        $gestionnaire = $this->createUserWithRole('gestionnaire', ['voir_membres', 'modifier_membre']);

        $statutId = DB::table('statuts_membres')->insertGetId([
            'association_id' => null,
            'code_statut' => 'suspendu',
            'description_statut' => 'Membre suspendu',
            'est_defaut' => false,
            'actif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $member = members::create([
            'association_id' => $this->associationId,
            'nom' => 'Dupont',
            'prenom' => 'Alice',
            'telephone' => '0102030405',
            'adresse' => 'Rue de test',
            'date_adhesion' => '2026-01-01',
            'statut' => 'actif',
        ]);

        $this->actingAs($gestionnaire, 'web')
            ->post("/members/{$member->id}/statut", ['statut_id' => $statutId])
            ->assertRedirect();

        $this->assertSame($statutId, (int) $member->fresh()->statut_id);
    }

    public function test_le_changement_de_statut_d_un_membre_est_refuse_sans_modifier_membre(): void
    {
        $auditeur = $this->createUserWithRole('auditeur', ['voir_membres']);

        $statutId = DB::table('statuts_membres')->insertGetId([
            'association_id' => null,
            'code_statut' => 'suspendu',
            'description_statut' => 'Membre suspendu',
            'est_defaut' => false,
            'actif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $member = members::create([
            'association_id' => $this->associationId,
            'nom' => 'Martin',
            'prenom' => 'Bob',
            'telephone' => '0607080910',
            'adresse' => 'Rue de test',
            'date_adhesion' => '2026-01-01',
            'statut' => 'actif',
        ]);

        $this->actingAs($auditeur, 'web')
            ->post("/members/{$member->id}/statut", ['statut_id' => $statutId])
            ->assertForbidden();

        $this->assertNull($member->fresh()->statut_id);
    }

    public function test_le_statut_d_un_utilisateur_se_change_avec_la_permission_modifier_utilisateur(): void
    {
        $gestionnaire = $this->createUserWithRole('gestionnaire', ['voir_utilisateurs', 'modifier_utilisateur']);

        $statutId = DB::table('statuts_users')->insertGetId([
            'association_id' => null,
            'code_statut' => 'suspendu',
            'description_statut' => 'Utilisateur suspendu',
            'est_defaut' => false,
            'actif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $target = Users::create([
            'association_id' => $this->associationId,
            'name' => 'Cible Test',
            'email' => 'cible@example.test',
            'password' => bcrypt('secret'),
            'role' => 'gestionnaire',
        ]);

        $this->actingAs($gestionnaire, 'web')
            ->post("/utilisateurs/{$target->id}/statut", ['statut_id' => $statutId])
            ->assertRedirect();

        $this->assertSame($statutId, (int) $target->fresh()->statut_id);
    }

    public function test_le_changement_de_statut_d_un_utilisateur_est_refuse_sans_permission_de_modification(): void
    {
        $auditeur = $this->createUserWithRole('auditeur', ['voir_utilisateurs']);

        $statutId = DB::table('statuts_users')->insertGetId([
            'association_id' => null,
            'code_statut' => 'suspendu',
            'description_statut' => 'Utilisateur suspendu',
            'est_defaut' => false,
            'actif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $target = Users::create([
            'association_id' => $this->associationId,
            'name' => 'Cible Refus',
            'email' => 'cible-refus@example.test',
            'password' => bcrypt('secret'),
            'role' => 'gestionnaire',
        ]);

        $this->actingAs($auditeur, 'web')
            ->post("/utilisateurs/{$target->id}/statut", ['statut_id' => $statutId])
            ->assertForbidden();

        $this->assertNull($target->fresh()->statut_id);
    }
}
