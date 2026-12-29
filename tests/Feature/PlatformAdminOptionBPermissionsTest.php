<?php

namespace Tests\Feature;

use App\Models\Users;
use App\Notifications\TempPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Association\Models\StatutUser;
use Tests\TestCase;

class PlatformAdminOptionBPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['actif' => 'Actif', 'desactive' => 'Désactivé'] as $code => $label) {
            StatutUser::withoutGlobalScopes()->firstOrCreate(
                ['association_id' => null, 'code_statut' => $code],
                ['description_statut' => $label, 'actif' => true, 'est_defaut' => true]
            );
        }
    }

    private function superAdmin(): Users
    {
        return Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Admin Option B',
            'email' => 'super.optb@example.test',
            'password' => bcrypt('Secret123!'),
            'role' => 'super_admin',
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);
    }

    private function platformRoleId(): int
    {
        return (int) DB::table('roles')
            ->whereNull('association_id')
            ->where('nom', 'platform_admin')
            ->value('id');
    }

    private function permissionId(string $nom): int
    {
        return (int) DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', $nom)
            ->value('id');
    }

    private function createPlatformAdminWithRole(string $email = 'pa.optb@example.test'): Users
    {
        $statutId = DB::table('statuts_users')
            ->whereNull('association_id')
            ->where('code_statut', 'actif')
            ->value('id');

        return Users::create([
            'association_id' => null,
            'is_super_admin' => false,
            'role_id' => $this->platformRoleId(),
            'statut_id' => $statutId,
            'name' => 'Admin Plateforme Option B',
            'email' => $email,
            'password' => bcrypt('Secret123!'),
            'role' => 'platform_admin',
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);
    }

    public function test_herite_des_permissions_plateforme_du_role_sauf_permissions_sensibles_et_associatives(): void
    {
        $roleId = $this->platformRoleId();

        // Même si les permissions de gestion des admins plateforme sont attachées
        // au rôle en base, elles ne doivent JAMAIS être héritées automatiquement.
        foreach (Users::NON_INHERITABLE_PLATFORM_PERMISSIONS as $sensitive) {
            $permId = $this->permissionId($sensitive);
            DB::table('roles_permissions')->updateOrInsert([
                'role_id' => $roleId,
                'permission_id' => $permId,
            ]);
        }

        // Vérifier aussi qu'une permission associative attachée au rôle n'est pas héritée hors contexte.
        $permCreerMembre = $this->permissionId('creer_membre');
        if ($permCreerMembre) {
            DB::table('roles_permissions')->updateOrInsert([
                'role_id' => $roleId,
                'permission_id' => $permCreerMembre,
            ]);
        }

        $admin = $this->createPlatformAdminWithRole();

        // Permissions *_plateforme standard héritées du rôle
        $this->assertTrue($admin->hasPermission('gerer_associations_plateforme'));
        $this->assertTrue($admin->hasPermission('consulter_statistiques_plateforme'));
        $this->assertTrue($admin->hasPermission('gerer_abonnements_plateforme'));

        // Cohérence exacte avec getPermissionsArray()
        $array = $admin->getPermissionsArray();
        $this->assertTrue($array['gerer_associations_plateforme'] ?? false);
        $this->assertTrue($array['consulter_statistiques_plateforme'] ?? false);

        // Permissions sensibles JAMAIS héritées
        foreach (Users::NON_INHERITABLE_PLATFORM_PERMISSIONS as $sensitive) {
            $this->assertFalse($admin->hasPermission($sensitive), "Ne doit pas hériter de {$sensitive}");
            $this->assertFalse($array[$sensitive] ?? false, "getPermissionsArray incohérent pour {$sensitive}");
        }

        // Permission associative JAMAIS héritée hors contexte d'administration d'association
        $this->assertFalse($admin->hasPermission('creer_membre'));
    }

    public function test_refus_individuel_prioritaire_puis_reinitialisation_revient_au_role(): void
    {
        $super = $this->superAdmin();
        $admin = $this->createPlatformAdminWithRole();
        $permStats = $this->permissionId('consulter_statistiques_plateforme');
        $permAbonn = $this->permissionId('gerer_abonnements_plateforme');

        // Initialement héritées du rôle
        $this->assertTrue($admin->hasPermission('consulter_statistiques_plateforme'));
        $this->assertTrue($admin->hasPermission('gerer_abonnements_plateforme'));

        // Super Admin refuse individuellement consulter_statistiques_plateforme
        $this->actingAs($super, 'web')
            ->post("/super-admin/platform-admins/{$admin->id}/permissions", [
                'permission_id' => $permStats,
                'autorise' => false,
            ])
            ->assertRedirect();

        $admin->refresh();
        $this->assertFalse($admin->hasPermission('consulter_statistiques_plateforme'));
        $this->assertTrue($admin->hasPermission('gerer_abonnements_plateforme'));

        // La page Permissions.vue reflète exactement l'état
        $this->actingAs($super, 'web')
            ->get("/super-admin/platform-admins/{$admin->id}/permissions")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SuperAdmin/PlatformAdmins/Permissions')
                ->where("platformAdmin.user_perms.{$permStats}.autorise", false)
                ->where('isSuperAdmin', true)
                ->has('nonInheritablePermissions'));

        // Réinitialisation -> supprime la ligne user_permissions -> revient au rôle (true)
        $this->actingAs($super, 'web')
            ->post("/super-admin/platform-admins/{$admin->id}/permissions/reset", [
                'permission_id' => $permStats,
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('user_permissions', [
            'user_id' => $admin->id,
            'permission_id' => $permStats,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'reinitialisation_permission_platform_admin',
            'user_id' => $super->id,
            'model_id' => $admin->id,
        ]);

        $admin->refresh();
        $this->assertTrue($admin->hasPermission('consulter_statistiques_plateforme'));

        // Refus groupé puis réinitialisation groupée
        $this->actingAs($super, 'web')
            ->post("/super-admin/platform-admins/{$admin->id}/permissions/groupe", [
                'permission_ids' => [$permStats, $permAbonn],
                'autorise' => false,
            ])
            ->assertRedirect();
        $this->assertFalse($admin->hasPermission('consulter_statistiques_plateforme'));
        $this->assertFalse($admin->hasPermission('gerer_abonnements_plateforme'));

        $this->actingAs($super, 'web')
            ->post("/super-admin/platform-admins/{$admin->id}/permissions/reset", [
                'permission_ids' => [$permStats, $permAbonn],
            ])
            ->assertRedirect();
        $this->assertTrue($admin->hasPermission('consulter_statistiques_plateforme'));
        $this->assertTrue($admin->hasPermission('gerer_abonnements_plateforme'));
    }

    public function test_permissions_globales_inchangees_lors_du_changement_dassociation_active(): void
    {
        $assocA = (int) DB::table('associations')->insertGetId(['nom' => 'Assoc A', 'statut' => 'en_activite']);
        $assocB = (int) DB::table('associations')->insertGetId(['nom' => 'Assoc B', 'statut' => 'en_activite']);

        // Créer un rôle local homonyme 'platform_admin' dans Assoc A (inactif) : ne doit avoir aucun effet.
        DB::table('roles')->insert([
            'association_id' => $assocA,
            'nom' => 'platform_admin',
            'statut' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = $this->createPlatformAdminWithRole();

        // Refus individuel sur gerer_devises_plateforme
        DB::table('user_permissions')->insert([
            'association_id' => null,
            'user_id' => $admin->id,
            'permission_id' => $this->permissionId('gerer_devises_plateforme'),
            'autorise' => false,
            'locked_by_superadmin' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([$assocA, $assocB] as $assocId) {
            $this->withSession(['active_association_id' => $assocId]);
            $this->assertTrue($admin->hasPermission('gerer_associations_plateforme'));
            $this->assertFalse($admin->hasPermission('gerer_devises_plateforme'));
            $this->assertFalse($admin->hasPermission('creer_administrateur_plateforme'));
        }
    }

    public function test_creation_enregistre_les_refus_explicites_et_les_accords_non_heritables(): void
    {
        Notification::fake();
        $super = $this->superAdmin();
        $permStats = $this->permissionId('consulter_statistiques_plateforme');
        $permAbonn = $this->permissionId('gerer_abonnements_plateforme');
        $permCreatePa = $this->permissionId('creer_administrateur_plateforme');

        // Créer un admin avec seulement consulter_statistiques_plateforme + creer_administrateur_plateforme
        $this->actingAs($super, 'web')
            ->post('/super-admin/platform-admins', [
                'name' => 'Nouveau PA Option B',
                'email' => 'new.pa.optb@example.test',
                'permission_ids' => [$permStats, $permCreatePa],
            ])
            ->assertRedirect();

        Notification::assertSentOnDemand(TempPasswordNotification::class);

        $created = Users::withoutGlobalScopes()->where('email', 'new.pa.optb@example.test')->firstOrFail();
        $this->assertTrue($created->force_password_change);
        $this->assertTrue($created->mfa_enabled);
        $this->assertTrue($created->hasPermission('consulter_statistiques_plateforme'));
        $this->assertTrue($created->hasPermission('creer_administrateur_plateforme'));
        $this->assertFalse($created->hasPermission('gerer_abonnements_plateforme'));

        // La permission héritable sélectionnée n'a pas besoin de ligne user_permissions
        $this->assertDatabaseMissing('user_permissions', [
            'user_id' => $created->id,
            'permission_id' => $permStats,
        ]);
        // La permission héritable décochée a un refus explicite
        $this->assertDatabaseHas('user_permissions', [
            'user_id' => $created->id,
            'permission_id' => $permAbonn,
            'autorise' => false,
        ]);
        // La permission non-héritable sélectionnée a un accord explicite
        $this->assertDatabaseHas('user_permissions', [
            'user_id' => $created->id,
            'permission_id' => $permCreatePa,
            'autorise' => true,
        ]);
    }

    public function test_un_delegue_ne_peut_pas_reinitialiser_une_permission_verrouillee_par_super_admin(): void
    {
        $super = $this->superAdmin();
        $delegue = $this->createPlatformAdminWithRole('delegue.optb@example.test');
        $cible = $this->createPlatformAdminWithRole('cible.optb@example.test');

        $permManage = $this->permissionId('gerer_permissions_administrateur_plateforme');
        $permStats = $this->permissionId('consulter_statistiques_plateforme');

        DB::table('user_permissions')->insert([
            'association_id' => null,
            'user_id' => $delegue->id,
            'permission_id' => $permManage,
            'autorise' => true,
            'locked_by_superadmin' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Super Admin verrouille consulter_statistiques_plateforme à false sur cible
        DB::table('user_permissions')->insert([
            'association_id' => null,
            'user_id' => $cible->id,
            'permission_id' => $permStats,
            'autorise' => false,
            'locked_by_superadmin' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Le délégué ne peut pas réinitialiser la permission verrouillée
        $this->actingAs($delegue, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}/permissions/reset", [
                'permission_id' => $permStats,
            ])
            ->assertForbidden();

        // Le délégué ne peut pas non plus modifier ses propres permissions
        $this->actingAs($delegue, 'web')
            ->post("/super-admin/platform-admins/{$delegue->id}/permissions/reset", [
                'permission_id' => $permManage,
            ])
            ->assertForbidden();

        // Le Super Admin peut la réinitialiser
        $this->actingAs($super, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}/permissions/reset", [
                'permission_id' => $permStats,
            ])
            ->assertRedirect();

        $this->assertTrue($cible->fresh()->hasPermission('consulter_statistiques_plateforme'));
    }
}
