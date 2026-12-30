<?php

namespace Tests\Feature;

use App\Models\Users;
use App\Notifications\TempPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlatformAdminAssociationAndPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): Users
    {
        return Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Admin Principal',
            'email' => 'super.assoc@example.test',
            'password' => bcrypt('secret'),
            'role' => 'super_admin',
        ]);
    }

    /** @param list<string> $permissions */
    private function platformAdmin(array $permissions = []): Users
    {
        $roleId = (int) DB::table('roles')
            ->whereNull('association_id')
            ->where('nom', 'platform_admin')
            ->value('id');

        if ($roleId) {
            DB::table('roles_permissions')->where('role_id', $roleId)->delete();
        }

        $user = Users::create([
            'association_id' => null,
            'is_super_admin' => false,
            'role_id' => $roleId ?: null,
            'name' => 'Admin Plateforme Assoc',
            'email' => 'admin.plateforme.assoc@example.test',
            'password' => bcrypt('secret'),
            'role' => 'platform_admin',
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);

        foreach ($permissions as $nom) {
            $permissionId = (int) DB::table('permissions')
                ->whereNull('association_id')
                ->where('nom', $nom)
                ->value('id');
            if ($permissionId) {
                DB::table('user_permissions')->insert([
                    'association_id' => null,
                    'user_id' => $user->id,
                    'permission_id' => $permissionId,
                    'autorise' => true,
                    'locked_by_superadmin' => true,
                ]);
            }
        }

        return $user;
    }

    private function association(): int
    {
        return (int) DB::table('associations')->insertGetId([
            'nom' => 'Association Déléguée',
            'statut' => 'en_activite',
        ]);
    }

    public function test_la_selection_dassociation_reconnait_ladmin_plateforme_dans_la_page_et_laudit(): void
    {
        $assocId = $this->association();
        $platform = $this->platformAdmin([
            'administrer_associations_plateforme',
            'gerer_associations_plateforme',
        ]);

        $this->actingAs($platform, 'web')
            ->get('/super-admin/administration-association')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SuperAdmin/AdministrationAssociation/Index')
                ->where('isSuperAdmin', false)
                ->where('adminAssociation.role_label', 'Administrateur Plateforme')
                ->where('adminAssociation.return_label', 'espace plateforme'));

        $this->actingAs($platform, 'web')
            ->post('/super-admin/administration-association/selectionner', ['association_id' => $assocId])
            ->assertRedirect('/dashboard');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'administration_association_entree',
            'user_id' => $platform->id,
            'association_id' => $assocId,
        ]);
        $entree = DB::table('audit_logs')->where('action', 'administration_association_entree')->latest('id')->value('nouvelles_valeurs');
        $this->assertSame('Administrateur Plateforme', json_decode((string) $entree, true)['role']);

        $this->actingAs($platform, 'web')
            ->post('/super-admin/administration-association/quitter')
            ->assertRedirect('/super-admin/administration-association');

        $sortie = DB::table('audit_logs')->where('action', 'administration_association_sortie')->latest('id')->value('nouvelles_valeurs');
        $this->assertSame('Administrateur Plateforme', json_decode((string) $sortie, true)['role']);
        $this->assertNull(session('active_association_id'));

        $super = $this->superAdmin();
        $this->actingAs($super, 'web')
            ->get('/super-admin/administration-association')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('isSuperAdmin', true)
                ->where('adminAssociation.role_label', 'Super Administrateur')
                ->where('adminAssociation.return_label', 'Super Admin'));

        $this->actingAs($super, 'web')
            ->withSession(['active_association_id' => $assocId])
            ->post('/super-admin/administration-association/quitter')
            ->assertRedirect('/super-admin/administration-association');

        $sortieSuper = DB::table('audit_logs')->where('action', 'administration_association_sortie')->latest('id')->value('nouvelles_valeurs');
        $this->assertSame('Super Administrateur', json_decode((string) $sortieSuper, true)['role']);
    }

    public function test_ladmin_plateforme_administrant_une_association_peut_creer_membres_et_cycles_comme_le_gestionnaire(): void
    {
        $assocId = $this->association();
        $platform = $this->platformAdmin(['administrer_associations_plateforme']);
        $statutId = (int) DB::table('statuts_membres')->whereNull('association_id')->where('code_statut', 'actif')->value('id');
        if (! $statutId) {
            $statutId = (int) DB::table('statuts_membres')->insertGetId([
                'association_id' => null,
                'code_statut' => 'actif',
                'description_statut' => 'Actif',
                'est_defaut' => true,
                'actif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $periodiciteId = (int) DB::table('periodicites')->insertGetId([
            'association_id' => $assocId,
            'code_periodicite' => 'mensuelle',
            'description' => 'Mensuelle',
            'duree_jours' => 30,
            'duree_mois' => 1,
            'est_defaut' => true,
            'actif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertNull($platform->effectiveAssociationId());
        $this->assertFalse($platform->hasPermission('creer_membre'));
        $this->assertFalse($platform->hasPermission('creer_cycle'));
        $this->assertFalse($platform->isAssociationAdmin());

        $this->actingAs($platform, 'web')
            ->post('/super-admin/administration-association/selectionner', ['association_id' => $assocId])
            ->assertRedirect('/dashboard');

        $platform->refresh();
        $this->assertSame($assocId, $platform->effectiveAssociationId());
        $this->assertTrue($platform->hasPermission('creer_membre'));
        $this->assertTrue($platform->hasPermission('creer_cycle'));
        $this->assertTrue($platform->isAssociationAdmin());
        $this->assertFalse($platform->hasPermission('consulter_audit_plateforme'));

        $this->actingAs($platform, 'web')
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.is_association_admin', true)
                ->where('auth.user.permissions.creer_membre', true)
                ->where('auth.user.permissions.creer_cycle', true));

        config()->set('ocr.required_on_create', false);

        $this->actingAs($platform, 'web')
            ->post('/members', [
                'nom' => 'Kouassi',
                'prenom' => 'Jean',
                'email' => 'membre.delegue@example.test',
                'telephone' => '+2250701992231',
                'pays_residence' => 'CI',
                'adresse' => 'Abidjan',
                'date_adhesion' => '2026-01-15',
                'statut_id' => $statutId,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('members', [
            'association_id' => $assocId,
            'email' => 'membre.delegue@example.test',
        ]);

        $this->actingAs($platform, 'web')
            ->post('/cycles', [
                'libelle' => 'Cycle Délégué',
                'montant_cotisation' => 10000,
                'montant_caution' => 0,
                'periodicite' => 'mensuelle',
                'periodicite_id' => $periodiciteId,
                'date_debut' => '2030-01-01',
                'delai_tolerance_jours' => 0,
                'membres' => [],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('cycles', [
            'association_id' => $assocId,
            'libelle' => 'Cycle Délégué',
        ]);

        $this->actingAs($platform, 'web')
            ->post('/super-admin/administration-association/quitter')
            ->assertRedirect();

        $platform->refresh();
        $this->assertNull($platform->effectiveAssociationId());
        $this->assertFalse($platform->hasPermission('creer_membre'));
        $this->assertFalse($platform->hasPermission('creer_cycle'));
        $this->assertFalse($platform->isAssociationAdmin());
    }

    public function test_sans_permission_dadministration_ladmin_plateforme_ne_recoit_aucun_droit_local(): void
    {
        $assocId = $this->association();
        $platform = $this->platformAdmin(['consulter_statistiques_plateforme']);

        $this->actingAs($platform, 'web')->get('/super-admin/administration-association')->assertForbidden();
        $this->actingAs($platform, 'web')
            ->post('/super-admin/administration-association/selectionner', ['association_id' => $assocId])
            ->assertForbidden();

        $this->assertFalse($platform->hasPermission('creer_membre'));

        $this->actingAs($platform, 'web')
            ->withSession(['active_association_id' => $assocId])
            ->get('/membres')
            ->assertForbidden();
    }

    public function test_la_page_des_permissions_dun_admin_plateforme_est_reservee_au_super_admin_et_controlee_par_groupe(): void
    {
        Notification::fake();
        $super = $this->superAdmin();
        $permAssoc = (int) DB::table('permissions')->whereNull('association_id')->where('nom', 'administrer_associations_plateforme')->value('id');
        $permStats = (int) DB::table('permissions')->whereNull('association_id')->where('nom', 'consulter_statistiques_plateforme')->value('id');

        $this->actingAs($super, 'web')
            ->post('/super-admin/platform-admins', [
                'name' => 'Admin Délégué',
                'email' => 'admin.delegue@example.test',
                'permission_ids' => [$permAssoc, $permStats],
            ])
            ->assertRedirect();

        Notification::assertSentOnDemand(TempPasswordNotification::class);

        $cible = Users::withoutGlobalScopes()->where('email', 'admin.delegue@example.test')->firstOrFail();
        $cible->forceFill(['force_password_change' => false, 'mfa_enabled' => false])->save();
        $this->assertTrue($cible->hasPermission('administrer_associations_plateforme'));
        $this->assertTrue($cible->hasPermission('consulter_statistiques_plateforme'));
        $this->assertFalse($cible->hasPermission('gerer_abonnements_plateforme'));

        $this->actingAs($super, 'web')
            ->get("/super-admin/platform-admins/{$cible->id}/permissions")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SuperAdmin/PlatformAdmins/Permissions')
                ->where('platformAdmin.id', $cible->id)
                ->has('platformPermissions')
                ->has('rolePermissionIds'));

        $this->actingAs($cible, 'web')->get("/super-admin/platform-admins/{$cible->id}/permissions")->assertForbidden();
        $this->actingAs($cible, 'web')->post("/super-admin/platform-admins/{$cible->id}/permissions/groupe", [
            'permission_ids' => [$permStats],
            'autorise' => false,
        ])->assertForbidden();

        $this->actingAs($super, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}/permissions/groupe", [
                'permission_ids' => [$permAssoc, $permStats],
                'autorise' => false,
            ])
            ->assertRedirect();

        $cible->refresh();
        $this->assertFalse($cible->hasPermission('administrer_associations_plateforme'));
        $this->assertFalse($cible->hasPermission('consulter_statistiques_plateforme'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'modification_permission_platform_admin_groupe',
            'user_id' => $super->id,
            'model_id' => $cible->id,
        ]);

        $this->actingAs($super, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}/permissions", [
                'permission_id' => $permAssoc,
                'autorise' => true,
            ])
            ->assertRedirect();

        $cible->refresh();
        $this->assertTrue($cible->hasPermission('administrer_associations_plateforme'));
        $this->assertFalse($cible->hasPermission('consulter_statistiques_plateforme'));
    }
}
