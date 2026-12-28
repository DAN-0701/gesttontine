<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PlatformAdminSupervisionTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): Users
    {
        return Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Admin Principal',
            'email' => 'super.principal@example.test',
            'password' => bcrypt('Secret123!'),
            'role' => 'super_admin',
        ]);
    }

    public function test_seul_super_admin_cree_et_supervise_un_administrateur_plateforme(): void
    {
        Notification::fake();

        $super = $this->superAdmin();
        $permVoirMembres = (int) DB::table('permissions')->whereNull('association_id')->where('nom', 'voir_membres')->value('id');
        $permSupprimerMembre = (int) DB::table('permissions')->whereNull('association_id')->where('nom', 'supprimer_membre')->value('id');

        $this->actingAs($super, 'web')
            ->post('/super-admin/platform-admins', [
                'name' => 'Opérateur Plateforme',
                'email' => 'operateur@example.test',
                'permission_ids' => [$permVoirMembres],
            ])
            ->assertRedirect();

        $platformAdmin = Users::withoutGlobalScopes()->where('email', 'operateur@example.test')->firstOrFail();
        $platformAdmin->forceFill([
            'force_password_change' => false,
            'mfa_enabled' => false,
        ])->save();

        $this->assertFalse($platformAdmin->isSuperAdmin());
        $this->assertTrue($platformAdmin->isPlatformAdmin());
        $this->assertTrue($platformAdmin->hasPermission('voir_membres'));
        $this->assertFalse($platformAdmin->hasPermission('supprimer_membre'));

        // L'administrateur plateforme ne peut accéder à la gestion des Super Admins ni se promouvoir
        $this->actingAs($platformAdmin, 'web')->get('/super-admin/super-admins')->assertForbidden();
        $this->actingAs($platformAdmin, 'web')->post('/super-admin/platform-admins', [
            'name' => 'Pirate',
            'email' => 'pirate@example.test',
        ])->assertForbidden();
        $this->actingAs($platformAdmin, 'web')->post("/super-admin/platform-admins/{$platformAdmin->id}/permissions", [
            'permission_id' => $permSupprimerMembre,
            'autorise' => true,
        ])->assertForbidden();
        $this->actingAs($platformAdmin, 'web')->post("/super-admin/super-admins/{$super->id}/toggle")->assertForbidden();

        // Le Super Admin peut retirer la permission et la verrouiller
        $this->actingAs($super, 'web')
            ->post("/super-admin/platform-admins/{$platformAdmin->id}/permissions", [
                'permission_id' => $permVoirMembres,
                'autorise' => false,
            ])
            ->assertRedirect();

        $platformAdmin->refresh();
        $this->assertFalse($platformAdmin->hasPermission('voir_membres'));
    }

    public function test_administrateur_plateforme_utilise_la_meme_interface_super_admin_limitee_a_ses_permissions(): void
    {
        Notification::fake();

        $super = $this->superAdmin();
        $permStats = (int) DB::table('permissions')->whereNull('association_id')->where('nom', 'consulter_statistiques_plateforme')->value('id');
        $permAssoc = (int) DB::table('permissions')->whereNull('association_id')->where('nom', 'gerer_associations_plateforme')->value('id');

        $this->actingAs($super, 'web')
            ->post('/super-admin/platform-admins', [
                'name' => 'Admin Plateforme UI',
                'email' => 'platform.ui@example.test',
                'permission_ids' => [$permStats, $permAssoc],
            ])
            ->assertRedirect();

        $platformAdmin = Users::withoutGlobalScopes()->where('email', 'platform.ui@example.test')->firstOrFail();
        $platformAdmin->forceFill([
            'force_password_change' => false,
            'mfa_enabled' => false,
        ])->save();

        // Retirer toutes les autres permissions héritées du rôle pour ce test
        $roleId = (int) $platformAdmin->role_id;
        DB::table('roles_permissions')->where('role_id', $roleId)->delete();

        // Accès au même dashboard & aux associations autorisées
        $this->assertSame('/super-admin/dashboard', $platformAdmin->homePath());
        $this->actingAs($platformAdmin, 'web')->get('/super-admin/dashboard')->assertOk();
        $this->actingAs($platformAdmin, 'web')->get('/super-admin/associations')->assertOk();

        // Redirection si un appel Inertia vise /modules/administrateur-plateforme
        // (409 avec X-Inertia-Location lorsque le client Inertia doit recharger)
        $inertiaResp = $this->actingAs($platformAdmin, 'web')
            ->get('/modules/administrateur-plateforme', ['X-Inertia' => 'true']);
        $this->assertTrue(
            in_array($inertiaResp->status(), [302, 409], true),
            'Attendu 302 ou 409, reçu '.$inertiaResp->status()
        );

        // Pages réservées au Super Admin ou non autorisées => 403
        $this->actingAs($platformAdmin, 'web')->get('/super-admin/super-admins')->assertForbidden();
        $this->actingAs($platformAdmin, 'web')->get('/super-admin/configuration-app')->assertForbidden();
        $this->actingAs($platformAdmin, 'web')->get('/super-admin/abonnements')->assertForbidden();
        $this->actingAs($platformAdmin, 'web')->get('/super-admin/audit-logs')->assertForbidden();
    }

    public function test_gestionnaire_ne_possede_jamais_de_permission_plateforme(): void
    {
        $assocId = (int) DB::table('associations')->insertGetId([
            'nom' => 'Assoc Isolée',
            'statut' => 'en_activite',
        ]);
        $gestionnaireRoleId = (int) DB::table('roles')
            ->whereNull('association_id')
            ->where('nom', 'gestionnaire')
            ->value('id');
        $actifId = (int) DB::table('statuts_users')
            ->whereNull('association_id')
            ->where('code_statut', 'actif')
            ->value('id');

        $gestionnaire = Users::create([
            'association_id' => $assocId,
            'is_super_admin' => false,
            'role_id' => $gestionnaireRoleId ?: null,
            'statut_id' => $actifId ?: null,
            'name' => 'Gestionnaire Local',
            'email' => 'gestionnaire.local@example.test',
            'password' => bcrypt('Secret123!'),
            'role' => 'gestionnaire',
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);

        foreach ([
            'gerer_associations_plateforme',
            'gerer_abonnements_plateforme',
            'gerer_comptes_plateforme',
            'gerer_roles_plateforme',
            'consulter_audit_plateforme',
            'consulter_statistiques_plateforme',
        ] as $perm) {
            $this->assertFalse($gestionnaire->hasPermission($perm), "Gestionnaire ne doit pas avoir {$perm}");
            $this->assertArrayNotHasKey($perm, $gestionnaire->getPermissionsArray());
        }

        $this->actingAs($gestionnaire, 'web')->get('/super-admin/dashboard')->assertForbidden();
        $this->actingAs($gestionnaire, 'web')->get('/super-admin/associations')->assertForbidden();
    }

    public function test_admin_plateforme_selectionne_une_association_et_conserve_le_contexte(): void
    {
        $assocId = (int) DB::table('associations')->insertGetId([
            'nom' => 'Assoc Administrée',
            'statut' => 'en_activite',
        ]);
        $roleId = (int) DB::table('roles')->whereNull('association_id')->where('nom', 'platform_admin')->value('id');
        $actifId = (int) DB::table('statuts_users')->whereNull('association_id')->where('code_statut', 'actif')->value('id');

        $platformAdmin = Users::create([
            'association_id' => null,
            'is_super_admin' => false,
            'role_id' => $roleId ?: null,
            'statut_id' => $actifId ?: null,
            'name' => 'Admin Assoc Context',
            'email' => 'admin.context@example.test',
            'password' => bcrypt('Secret123!'),
            'role' => 'platform_admin',
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);

        $this->actingAs($platformAdmin, 'web')
            ->post('/super-admin/administration-association/selectionner', ['association_id' => $assocId])
            ->assertRedirect('/dashboard');

        $this->assertSame($assocId, (int) session('active_association_id'));

        $this->actingAs($platformAdmin, 'web')
            ->withSession(['active_association_id' => $assocId])
            ->get('/dashboard')
            ->assertOk();

        $this->actingAs($this->superAdmin(), 'web')
            ->get('/super-admin/platform-admins')
            ->assertOk();
    }
}
