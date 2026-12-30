<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Association\Models\Association;
use Modules\Association\Models\Permission;
use Modules\Association\Models\Role;
use Tests\TestCase;

class PlatformPermissionLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_gestionnaire_cannot_modify_or_reset_permission_set_by_platform_admin_even_when_granted(): void
    {
        $association = Association::create([
            'nom' => 'Assoc Lock Test',
            'statut' => 'en_activite',
        ]);

        $gestionnaireRole = Role::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('nom', 'gestionnaire')
            ->firstOrFail();

        $tresorierRole = Role::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('nom', 'tresorier')
            ->firstOrFail();

        $platformAdminRole = Role::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('nom', 'platform_admin')
            ->firstOrFail();

        $superAdmin = Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Admin Lock',
            'email' => 'super.lock@example.test',
            'password' => bcrypt('Secret123!'),
            'role' => 'super_admin',
        ]);

        $platformAdmin = Users::create([
            'association_id' => null,
            'role_id' => $platformAdminRole->id,
            'is_super_admin' => false,
            'is_platform_admin' => true,
            'name' => 'Platform Admin Lock',
            'email' => 'platform.lock@example.test',
            'password' => bcrypt('Secret123!'),
            'role' => 'platform_admin',
        ]);

        $gestionnaire = Users::create([
            'association_id' => $association->id,
            'role_id' => $gestionnaireRole->id,
            'name' => 'Gestionnaire Lock',
            'email' => 'gestionnaire.lock@example.test',
            'password' => bcrypt('Secret123!'),
            'role' => 'gestionnaire',
        ]);

        $targetUser = Users::create([
            'association_id' => $association->id,
            'role_id' => $tresorierRole->id,
            'name' => 'Trésorier Lock',
            'email' => 'tresorier.lock@example.test',
            'password' => bcrypt('Secret123!'),
            'role' => 'tresorier',
        ]);

        $permission = Permission::withoutGlobalScopes()->firstOrCreate(
            ['nom' => 'creer_membre', 'association_id' => null],
            ['description' => 'Créer un membre']
        );

        $url = "/administration/utilisateurs/{$targetUser->id}/permissions";
        $bulkUrl = "/administration/utilisateurs/{$targetUser->id}/permissions/groupe";
        $resetUrl = "/administration/utilisateurs/{$targetUser->id}/permissions/reset";

        // 1. L'Administrateur plateforme accorde la permission => elle doit être verrouillée contre le Gestionnaire.
        $this->actingAs($platformAdmin, 'web')
            ->withSession(['active_association_id' => $association->id])
            ->post($url, [
                'permission_id' => $permission->id,
                'autorise' => true,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('user_permissions', [
            'user_id' => $targetUser->id,
            'permission_id' => $permission->id,
            'autorise' => true,
            'locked_by_superadmin' => true,
        ]);
        $this->assertTrue($targetUser->fresh()->hasPermission('creer_membre'));

        // 2. Le Gestionnaire tente de modifier individuellement => 403.
        $this->actingAs($gestionnaire, 'web')
            ->post($url, [
                'permission_id' => $permission->id,
                'autorise' => false,
            ])
            ->assertForbidden();
        $this->assertTrue($targetUser->fresh()->hasPermission('creer_membre'));

        // 3. Le Gestionnaire tente de modifier en groupe => ignoré, reste autorisé et verrouillé.
        $this->actingAs($gestionnaire, 'web')
            ->post($bulkUrl, [
                'permission_ids' => [$permission->id],
                'autorise' => false,
            ])
            ->assertRedirect();
        $this->assertTrue($targetUser->fresh()->hasPermission('creer_membre'));

        // 4. Le Gestionnaire tente de réinitialiser => ignoré, reste présent et verrouillé.
        $this->actingAs($gestionnaire, 'web')
            ->post($resetUrl, [
                'permission_id' => $permission->id,
            ])
            ->assertRedirect();
        $this->assertDatabaseHas('user_permissions', [
            'user_id' => $targetUser->id,
            'permission_id' => $permission->id,
            'autorise' => true,
            'locked_by_superadmin' => true,
        ]);

        // 5. Le Super Admin conserve la possibilité de modifier/révoquer le droit verrouillé.
        $this->actingAs($superAdmin, 'web')
            ->withSession(['active_association_id' => $association->id])
            ->post($url, [
                'permission_id' => $permission->id,
                'autorise' => false,
            ])
            ->assertRedirect();
        $this->assertFalse($targetUser->fresh()->hasPermission('creer_membre'));

        // 6. Et le Gestionnaire ne peut toujours pas la réactiver.
        $this->actingAs($gestionnaire, 'web')
            ->post($url, [
                'permission_id' => $permission->id,
                'autorise' => true,
            ])
            ->assertForbidden();
        $this->assertFalse($targetUser->fresh()->hasPermission('creer_membre'));
    }
}
