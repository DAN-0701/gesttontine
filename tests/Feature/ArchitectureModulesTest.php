<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ArchitectureModulesTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): Users
    {
        return Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Admin Test',
            'email' => 'super.modules@example.test',
            'password' => bcrypt('secret'),
            'role' => 'super_admin',
        ]);
    }

    private function association(): int
    {
        return (int) DB::table('associations')->insertGetId([
            'nom' => 'Association Modules',
            'statut' => 'en_activite',
        ]);
    }

    private function platformAdmin(?int $permissionId = null): Users
    {
        $roleId = (int) DB::table('roles')
            ->whereNull('association_id')
            ->where('nom', 'platform_admin')
            ->value('id');

        $user = Users::create([
            'association_id' => null,
            'is_super_admin' => false,
            'role_id' => $roleId,
            'name' => 'Admin Plateforme Test',
            'email' => 'plateforme.modules@example.test',
            'password' => bcrypt('secret'),
            'role' => 'platform_admin',
        ]);

        if ($permissionId !== null) {
            DB::table('user_permissions')->insert([
                'association_id' => null,
                'user_id' => $user->id,
                'permission_id' => $permissionId,
                'autorise' => true,
                'locked_by_superadmin' => true,
            ]);
        }

        return $user;
    }

    private function associationUser(int $associationId, string $roleName): Users
    {
        $roleId = (int) DB::table('roles')
            ->where('association_id', $associationId)
            ->where('nom', $roleName)
            ->value('id');

        return Users::create([
            'association_id' => $associationId,
            'role_id' => $roleId ?: null,
            'name' => 'Utilisateur '.$roleName,
            'email' => $roleName.'.modules@example.test',
            'password' => bcrypt('secret'),
            'role' => $roleName,
        ]);
    }

    public function test_les_trois_modules_sont_enregistres_et_separement_accessibles(): void
    {
        $super = $this->superAdmin();
        $associationId = $this->association();

        $permissionId = (int) DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'gerer_associations_plateforme')
            ->value('id');
        $platform = $this->platformAdmin($permissionId);

        // Le tableau de bord plateforme exige désormais aussi la permission dédiée
        // « consulter_statistiques_plateforme » (contrôle granulaire ajouté après ce test).
        $statsPermissionId = (int) DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'consulter_statistiques_plateforme')
            ->value('id');
        DB::table('user_permissions')->insert([
            'user_id' => $platform->id,
            'permission_id' => $statsPermissionId,
            'association_id' => null,
            'autorise' => true,
            'locked_by_superadmin' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach (['gestionnaire', 'responsable_operations', 'tresorier'] as $roleName) {
            DB::table('roles')->insertGetId([
                'association_id' => $associationId,
                'nom' => $roleName,
                'description' => $roleName,
                'statut' => true,
                'est_defaut' => false,
            ]);
        }
        $gestionnaire = $this->associationUser($associationId, 'gestionnaire');
        $responsable = $this->associationUser($associationId, 'responsable_operations');

        $this->actingAs($super, 'web')
            ->get('/modules/super-admin')
            ->assertOk()
            ->assertJsonPath('module', 'SuperAdmin')
            ->assertJsonPath('user.is_super_admin', true);
        $this->actingAs($super, 'web')->get('/modules/administrateur-plateforme')->assertForbidden();
        $this->actingAs($super, 'web')->get('/modules/gestionnaire')->assertRedirect();
        $this->actingAs($super, 'web')->get('/super-admin/dashboard')->assertOk();

        $this->actingAs($platform, 'web')
            ->get('/modules/administrateur-plateforme')
            ->assertOk()
            ->assertJsonPath('module', 'AdministrateurPlateforme')
            ->assertJsonPath('user.is_platform_admin', true);
        $this->actingAs($platform, 'web')
            ->get('/modules/administrateur-plateforme/associations')
            ->assertOk()
            ->assertJsonFragment(['nom' => 'Association Modules']);
        $this->actingAs($platform, 'web')->get('/modules/super-admin')->assertForbidden();
        $this->actingAs($platform, 'web')->get('/modules/gestionnaire')->assertForbidden();
        $this->actingAs($platform, 'web')->get('/super-admin/dashboard')->assertOk();
        $this->actingAs($platform, 'web')->get('/super-admin/super-admins')->assertForbidden();

        $this->actingAs($gestionnaire, 'web')
            ->get('/modules/gestionnaire')
            ->assertOk()
            ->assertJsonPath('module', 'Gestionnaire')
            ->assertJsonPath('user.is_gestionnaire', true)
            ->assertJsonPath('association.id', $associationId);
        $this->actingAs($gestionnaire, 'web')->get('/modules/gestionnaire/roles')->assertOk();
        $this->actingAs($gestionnaire, 'web')->get('/modules/super-admin')->assertForbidden();
        $this->actingAs($gestionnaire, 'web')->get('/modules/administrateur-plateforme')->assertForbidden();
        $this->actingAs($gestionnaire, 'web')->withSession(['active_association_id' => $associationId])
            ->get('/administration/roles')
            ->assertOk();

        $this->actingAs($responsable, 'web')->get('/modules/gestionnaire')->assertForbidden();
    }

    public function test_un_compte_entreprise_sans_role_global_ne_recoit_aucun_privilige_implicite(): void
    {
        $company = Users::create([
            'association_id' => null,
            'is_super_admin' => false,
            'name' => 'Compte Entreprise',
            'email' => 'entreprise.modules@example.test',
            'password' => bcrypt('secret'),
            'role' => 'utilisateur',
        ]);

        $this->assertFalse($company->isSuperAdmin());
        $this->assertFalse($company->isPlatformAdmin());
        $this->assertTrue($company->isCompanyAccount());
        $this->assertFalse($company->isGestionnaire());

        $this->actingAs($company, 'web')->get('/modules/super-admin')->assertForbidden();
        $this->actingAs($company, 'web')->get('/modules/administrateur-plateforme')->assertForbidden();
        $this->actingAs($company, 'web')->get('/modules/gestionnaire')->assertForbidden();
        $this->actingAs($company, 'web')->get('/super-admin/dashboard')->assertForbidden();
    }

    public function test_une_permission_plateforme_retiree_par_le_super_admin_bloque_la_liste_des_associations(): void
    {
        $platform = $this->platformAdmin();

        $permissionId = (int) DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'gerer_associations_plateforme')
            ->value('id');
        $roleId = (int) DB::table('roles')
            ->whereNull('association_id')
            ->where('nom', 'platform_admin')
            ->value('id');
        DB::table('roles_permissions')
            ->where('role_id', $roleId)
            ->where('permission_id', $permissionId)
            ->delete();

        $response = $this->actingAs($platform, 'web')
            ->get('/modules/administrateur-plateforme')
            ->assertOk();
        $this->assertNotContains('gerer_associations_plateforme', $response->json('permissions_plateforme'));
        $this->actingAs($platform, 'web')
            ->get('/modules/administrateur-plateforme/associations')
            ->assertForbidden();
    }
}
