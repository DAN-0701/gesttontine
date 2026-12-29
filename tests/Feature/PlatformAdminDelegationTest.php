<?php

namespace Tests\Feature;

use App\Models\Users;
use App\Notifications\TempPasswordNotification;
use App\Support\AccountStatus;
use App\Support\PlatformNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Association\Models\StatutUser;
use Tests\TestCase;

class PlatformAdminDelegationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Ces statuts globaux sont fournis en production par PlatformDefaultSeeder.
        foreach (['actif' => 'Utilisateur actif', 'desactive' => 'Utilisateur désactivé'] as $code => $label) {
            StatutUser::withoutGlobalScopes()->firstOrCreate(
                ['association_id' => null, 'code_statut' => $code],
                ['description_statut' => $label, 'actif' => true, 'est_defaut' => true]
            );
        }
    }

    private function superAdmin(): Users
    {
        $existant = Users::withoutGlobalScopes()->where('email', 'super.delegation@example.test')->first();
        if ($existant) {
            return $existant;
        }

        return Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Admin Délégation',
            'email' => 'super.delegation@example.test',
            'password' => bcrypt('Secret123!'),
            'role' => 'super_admin',
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function platformAdmin(array $permissions, string $email = 'delegue@example.test'): Users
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
            'statut_id' => $this->statutId('actif'),
            'name' => 'Admin Plateforme Délégué',
            'email' => $email,
            'password' => bcrypt('Secret123!'),
            'role' => 'platform_admin',
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);

        foreach ($permissions as $nom) {
            $this->donnerPermission($user, $nom, true, true);
        }

        return $user;
    }

    private function donnerPermission(Users $user, string $nom, bool $autorise, bool $verrouille = false): int
    {
        $permissionId = (int) DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', $nom)
            ->value('id');

        $this->assertGreaterThan(0, $permissionId, "La permission {$nom} doit exister.");

        DB::table('user_permissions')->updateOrInsert(
            ['user_id' => $user->id, 'permission_id' => $permissionId],
            [
                'association_id' => null,
                'autorise' => $autorise,
                'locked_by_superadmin' => $verrouille,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        return $permissionId;
    }

    private function statutId(string $code): ?int
    {
        $id = DB::table('statuts_users')
            ->whereNull('association_id')
            ->where('code_statut', $code)
            ->value('id');

        return $id ? (int) $id : null;
    }

    public function test_plateforme_et_roles_associes_sans_permission_de_gestion_recoivent_403_partout(): void
    {
        Notification::fake();

        $sansDroit = $this->platformAdmin([]);
        $cible = $this->platformAdmin(['consulter_statistiques_plateforme'], 'cible@example.test');
        $super = $this->superAdmin();

        $routes = [
            ['get', '/super-admin/platform-admins', []],
            ['get', "/super-admin/platform-admins/{$cible->id}/permissions", []],
            ['post', '/super-admin/platform-admins', ['name' => 'Nouveau', 'email' => 'nouveau@example.test']],
            ['post', "/super-admin/platform-admins/{$cible->id}", ['name' => 'Modifié', 'email' => 'cible.modifiee@example.test']],
            ['post', "/super-admin/platform-admins/{$cible->id}/toggle", []],
            ['post', "/super-admin/platform-admins/{$cible->id}/supprimer", []],
            ['post', "/super-admin/platform-admins/{$cible->id}/restaurer", []],
            ['post', "/super-admin/platform-admins/{$cible->id}/permissions", ['permission_id' => $this->permissionId('consulter_audit_plateforme'), 'autorise' => true]],
            ['post', "/super-admin/platform-admins/{$cible->id}/permissions/groupe", ['permission_ids' => [$this->permissionId('consulter_audit_plateforme')], 'autorise' => true]],
        ];

        foreach ($routes as [$method, $uri, $payload]) {
            $this->actingAs($sansDroit, 'web')->{$method}($uri, $payload)->assertForbidden();
            $this->actingAs($super, 'web')->get('/super-admin/platform-admins')->assertOk();
        }

        $gestionnaireRoleId = (int) DB::table('roles')->where('nom', 'gestionnaire')->value('id');
        $gestionnaire = Users::create([
            'association_id' => (int) DB::table('associations')->insertGetId(['nom' => 'Assoc X', 'statut' => 'en_activite']),
            'is_super_admin' => false,
            'role_id' => $gestionnaireRoleId ?: null,
            'statut_id' => $this->statutId('actif'),
            'name' => 'Gestionnaire Local',
            'email' => 'gestionnaire.local.deleg@example.test',
            'password' => bcrypt('Secret123!'),
            'role' => 'gestionnaire',
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);

        foreach ($routes as [$method, $uri, $payload]) {
            $this->actingAs($gestionnaire, 'web')->{$method}($uri, $payload)->assertForbidden();
        }

        $this->assertFalse(Users::withoutGlobalScopes()->where('email', 'nouveau@example.test')->exists());
        $this->assertFalse(Users::withoutGlobalScopes()->where('email', 'cible.modifiee@example.test')->exists());
        $this->assertFalse($cible->fresh()->trashed());
        $this->assertTrue(AccountStatus::isUserAllowed($cible->fresh()));
        Notification::assertNothingSent();
    }

    private function permissionId(string $nom): int
    {
        return (int) DB::table('permissions')->whereNull('association_id')->where('nom', $nom)->value('id');
    }

    public function test_lecture_liste_et_drapeaux_par_permission_et_homepath_accessible(): void
    {
        $attendus = [
            'creer_administrateur_plateforme' => ['can_create' => true, 'can_edit' => false, 'can_toggle' => false, 'can_manage_permissions' => false],
            'modifier_administrateur_plateforme' => ['can_create' => false, 'can_edit' => true, 'can_toggle' => false, 'can_manage_permissions' => false],
            'activer_desactiver_administrateur_plateforme' => ['can_create' => false, 'can_edit' => false, 'can_toggle' => true, 'can_manage_permissions' => false],
            'gerer_permissions_administrateur_plateforme' => ['can_create' => false, 'can_edit' => false, 'can_toggle' => false, 'can_manage_permissions' => true],
        ];

        foreach ($attendus as $permission => $flags) {
            $acteur = $this->platformAdmin([$permission], "lecture.{$permission}@example.test");

            $this->actingAs($acteur, 'web')
                ->get('/super-admin/platform-admins')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('SuperAdmin/PlatformAdmins/Index')
                    ->where('managementPermissions.can_create', $flags['can_create'])
                    ->where('managementPermissions.can_edit', $flags['can_edit'])
                    ->where('managementPermissions.can_toggle', $flags['can_toggle'])
                    ->where('managementPermissions.can_manage_permissions', $flags['can_manage_permissions']));

            $this->assertSame('/super-admin/platform-admins', $acteur->homePath(), "homePath pour {$permission}");
            $this->actingAs($acteur, 'web')->get($acteur->homePath())->assertOk();

            $groupes = PlatformNavigation::groups($acteur);
            $labels = collect($groupes)->flatMap(fn ($g) => collect($g['items'])->pluck('label'))->all();
            $this->assertContains('Administrateurs plateforme', $labels, "Menu visible pour {$permission}");
        }
    }

    public function test_chaque_permission_de_gestion_n_autorise_que_son_action_d_ecriture(): void
    {
        Notification::fake();
        $cible = $this->platformAdmin(['consulter_statistiques_plateforme'], 'cible.matrice@example.test');
        $permAudit = $this->permissionId('consulter_audit_plateforme');

        $createur = $this->platformAdmin(['creer_administrateur_plateforme'], 'createur.seul@example.test');
        $this->actingAs($createur, 'web')->post("/super-admin/platform-admins/{$cible->id}", ['name' => 'X', 'email' => 'x@example.test'])->assertForbidden();
        $this->actingAs($createur, 'web')->post("/super-admin/platform-admins/{$cible->id}/toggle")->assertForbidden();
        $this->actingAs($createur, 'web')->post("/super-admin/platform-admins/{$cible->id}/supprimer")->assertForbidden();
        $this->actingAs($createur, 'web')->post("/super-admin/platform-admins/{$cible->id}/permissions", ['permission_id' => $permAudit, 'autorise' => true])->assertForbidden();

        $editeur = $this->platformAdmin(['modifier_administrateur_plateforme'], 'editeur.seul@example.test');
        $this->actingAs($editeur, 'web')->post('/super-admin/platform-admins', ['name' => 'Y', 'email' => 'y@example.test'])->assertForbidden();
        $this->actingAs($editeur, 'web')->post("/super-admin/platform-admins/{$cible->id}/toggle")->assertForbidden();
        $this->actingAs($editeur, 'web')->post("/super-admin/platform-admins/{$cible->id}/supprimer")->assertForbidden();
        $this->actingAs($editeur, 'web')->post("/super-admin/platform-admins/{$cible->id}/permissions", ['permission_id' => $permAudit, 'autorise' => true])->assertForbidden();

        $gestionnaireStatut = $this->platformAdmin(['activer_desactiver_administrateur_plateforme'], 'statut.seul@example.test');
        $this->actingAs($gestionnaireStatut, 'web')->post('/super-admin/platform-admins', ['name' => 'Z', 'email' => 'z@example.test'])->assertForbidden();
        $this->actingAs($gestionnaireStatut, 'web')->post("/super-admin/platform-admins/{$cible->id}", ['name' => 'Z', 'email' => 'z2@example.test'])->assertForbidden();
        $this->actingAs($gestionnaireStatut, 'web')->post("/super-admin/platform-admins/{$cible->id}/permissions", ['permission_id' => $permAudit, 'autorise' => true])->assertForbidden();

        $gestionnairePerms = $this->platformAdmin(['gerer_permissions_administrateur_plateforme'], 'perms.seul@example.test');
        $this->actingAs($gestionnairePerms, 'web')->post('/super-admin/platform-admins', ['name' => 'W', 'email' => 'w@example.test'])->assertForbidden();
        $this->actingAs($gestionnairePerms, 'web')->post("/super-admin/platform-admins/{$cible->id}", ['name' => 'W', 'email' => 'w2@example.test'])->assertForbidden();
        $this->actingAs($gestionnairePerms, 'web')->post("/super-admin/platform-admins/{$cible->id}/toggle")->assertForbidden();
        $this->actingAs($gestionnairePerms, 'web')->post("/super-admin/platform-admins/{$cible->id}/supprimer")->assertForbidden();

        $cible->refresh();
        $this->assertSame('Admin Plateforme Délégué', $cible->name);
        $this->assertTrue(AccountStatus::isUserAllowed($cible));
        $this->assertFalse($cible->trashed());
        $this->assertFalse($cible->hasPermission('consulter_audit_plateforme'));
        Notification::assertNothingSent();
    }

    public function test_creation_par_admin_delegue_permissions_initiales_et_verrouillage(): void
    {
        Notification::fake();

        $createurSeul = $this->platformAdmin(['creer_administrateur_plateforme'], 'createur@example.test');
        $permStats = $this->permissionId('consulter_statistiques_plateforme');
        $permVoirMembres = $this->permissionId('voir_membres');

        // Sans gerer_permissions_administrateur_plateforme : pas d'attribution initiale (aucun compte créé).
        $this->actingAs($createurSeul, 'web')
            ->post('/super-admin/platform-admins', [
                'name' => 'Interdit Initial',
                'email' => 'interdit.initial@example.test',
                'permission_ids' => [$permStats],
            ])
            ->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'interdit.initial@example.test']);

        // Création simple sans permission initiale : autorisée, non verrouillée par Super Admin.
        $this->actingAs($createurSeul, 'web')
            ->post('/super-admin/platform-admins', [
                'name' => 'Créé Par Délégué',
                'email' => 'cree.delegue@example.test',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $cree = Users::withoutGlobalScopes()->where('email', 'cree.delegue@example.test')->firstOrFail();
        $this->assertFalse((bool) $cree->is_super_admin);
        $this->assertTrue($cree->isPlatformAdmin());
        $this->assertTrue((bool) $cree->force_password_change);
        $this->assertSame(0, DB::table('user_permissions')->where('user_id', $cree->id)->count());
        Notification::assertSentOnDemand(TempPasswordNotification::class);

        // Avec les deux permissions : uniquement le catalogue plateforme est accepté.
        $createurComplet = $this->platformAdmin(
            ['creer_administrateur_plateforme', 'gerer_permissions_administrateur_plateforme'],
            'createur.complet@example.test'
        );

        $this->actingAs($createurComplet, 'web')
            ->post('/super-admin/platform-admins', [
                'name' => 'Non Plateforme',
                'email' => 'non.plateforme@example.test',
                'permission_ids' => [$permVoirMembres],
            ])
            ->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'non.plateforme@example.test']);

        $this->actingAs($createurComplet, 'web')
            ->post('/super-admin/platform-admins', [
                'name' => 'Créé Avec Stats',
                'email' => 'cree.stats@example.test',
                'permission_ids' => [$permStats],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $creeStats = Users::withoutGlobalScopes()->where('email', 'cree.stats@example.test')->firstOrFail();
        $this->assertTrue($creeStats->hasPermission('consulter_statistiques_plateforme'));
        $this->assertSame('/super-admin/dashboard', $creeStats->homePath());
        $this->assertDatabaseHas('user_permissions', [
            'user_id' => $creeStats->id,
            'permission_id' => $permStats,
            'autorise' => true,
            'locked_by_superadmin' => false,
        ]);

        // Le Super Admin conserve la possibilité d'attribuer une permission non plateforme et verrouillée.
        $this->actingAs($this->superAdmin(), 'web')
            ->post("/super-admin/platform-admins/{$creeStats->id}/permissions", [
                'permission_id' => $permVoirMembres,
                'autorise' => true,
            ])
            ->assertRedirect();
        $this->assertDatabaseHas('user_permissions', [
            'user_id' => $creeStats->id,
            'permission_id' => $permVoirMembres,
            'autorise' => true,
            'locked_by_superadmin' => true,
        ]);
    }

    public function test_modification_nom_email_validation_unicite_et_comptes_proteges(): void
    {
        $acteur = $this->platformAdmin(['modifier_administrateur_plateforme'], 'modifieur@example.test');
        $cible = $this->platformAdmin([], 'cible.edit@example.test');
        $super = $this->superAdmin();

        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}", [
                'name' => 'Nom Modifié Par Délégué',
                'email' => 'cible.nouveau.email@example.test',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'id' => $cible->id,
            'name' => 'Nom Modifié Par Délégué',
            'email' => 'cible.nouveau.email@example.test',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $acteur->id,
            'action' => 'modification_platform_admin',
        ]);

        // Email déjà pris : erreur de validation, pas de modification.
        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}", [
                'name' => 'Autre Nom',
                'email' => $super->email,
            ])
            ->assertSessionHasErrors('email');
        $this->assertSame('cible.nouveau.email@example.test', $cible->fresh()->email);

        // Un Super Admin ou un utilisateur associatif ne peut pas être ciblé par ces routes (404).
        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$super->id}", [
                'name' => 'Piratage',
                'email' => 'pirate.super@example.test',
            ])
            ->assertNotFound();
        $this->assertSame('Super Admin Délégation', $super->fresh()->name);
    }

    public function test_activation_desactivation_suppression_restauration_et_auto_protection(): void
    {
        $acteur = $this->platformAdmin(['activer_desactiver_administrateur_plateforme'], 'statut.manager@example.test');
        $cible = $this->platformAdmin([], 'cible.statut@example.test');
        $super = $this->superAdmin();

        // Désactivation puis réactivation d'un autre compte.
        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}/toggle")
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertFalse(AccountStatus::isUserAllowed($cible->fresh()));

        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}/toggle")
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertTrue(AccountStatus::isUserAllowed($cible->fresh()));

        // Auto-désactivation et auto-suppression refusées (flash error, état conservé).
        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$acteur->id}/toggle")
            ->assertSessionHas('error');
        $this->assertTrue(AccountStatus::isUserAllowed($acteur->fresh()));

        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$acteur->id}/supprimer")
            ->assertSessionHas('error');
        $this->assertFalse($acteur->fresh()->trashed());

        // Suppression logique puis restauration d'un autre compte.
        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}/supprimer")
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertTrue($cible->fresh()->trashed());

        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}/restaurer")
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertFalse($cible->fresh()->trashed());
        $this->assertTrue(AccountStatus::isUserAllowed($cible->fresh()));

        // Un Super Admin ne peut ni être désactivé ni supprimé via ces routes.
        $this->actingAs($acteur, 'web')->post("/super-admin/platform-admins/{$super->id}/toggle")->assertNotFound();
        $this->actingAs($acteur, 'web')->post("/super-admin/platform-admins/{$super->id}/supprimer")->assertNotFound();
        $this->assertFalse($super->fresh()->trashed());
        $this->assertTrue(AccountStatus::isUserAllowed($super->fresh()));
    }

    public function test_gestion_des_permissions_droits_directs_groupes_verrous_et_auto_protection(): void
    {
        $acteur = $this->platformAdmin(['gerer_permissions_administrateur_plateforme'], 'perms.manager@example.test');
        $cible = $this->platformAdmin([], 'cible.perms@example.test');
        $autreCible = $this->platformAdmin([], 'cible.perms2@example.test');

        $permStats = $this->permissionId('consulter_statistiques_plateforme');
        $permAudit = $this->permissionId('consulter_audit_plateforme');
        $permRoles = $this->permissionId('gerer_roles_plateforme');

        // Page permissions : canEdit vrai pour un tiers, faux pour soi-même.
        $this->actingAs($acteur, 'web')
            ->get("/super-admin/platform-admins/{$cible->id}/permissions")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SuperAdmin/PlatformAdmins/Permissions')
                ->where('canEdit', true)
                ->where('canManagePermissions', true)
                ->has('platformPermissions')
                ->has('rolePermissionIds'));

        $this->actingAs($acteur, 'web')
            ->get("/super-admin/platform-admins/{$acteur->id}/permissions")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canEdit', false));

        // Consultation seule pour un titulaire d'une autre permission de gestion.
        $lecteur = $this->platformAdmin(['modifier_administrateur_plateforme'], 'lecteur.perms@example.test');
        $this->actingAs($lecteur, 'web')
            ->get("/super-admin/platform-admins/{$cible->id}/permissions")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canEdit', false));
        $this->actingAs($lecteur, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}/permissions", ['permission_id' => $permStats, 'autorise' => true])
            ->assertForbidden();
        $this->actingAs($lecteur, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}/permissions/groupe", ['permission_ids' => [$permStats], 'autorise' => true])
            ->assertForbidden();

        // Accorder / retirer individuellement : appliqué et non verrouillé.
        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}/permissions", ['permission_id' => $permStats, 'autorise' => true])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertTrue($cible->fresh()->hasPermission('consulter_statistiques_plateforme'));

        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}/permissions", ['permission_id' => $permStats, 'autorise' => false])
            ->assertRedirect();
        $this->assertFalse($cible->fresh()->hasPermission('consulter_statistiques_plateforme'));

        // Attribution en groupe.
        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}/permissions/groupe", [
                'permission_ids' => [$permStats, $permAudit],
                'autorise' => true,
            ])
            ->assertRedirect();
        $this->assertTrue($cible->fresh()->hasPermission('consulter_statistiques_plateforme'));
        $this->assertTrue($cible->fresh()->hasPermission('consulter_audit_plateforme'));

        // Auto-attribution interdite (directe et en groupe).
        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$acteur->id}/permissions", ['permission_id' => $permRoles, 'autorise' => true])
            ->assertForbidden();
        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$acteur->id}/permissions/groupe", [
                'permission_ids' => [$permRoles, $permStats],
                'autorise' => true,
            ])
            ->assertForbidden();
        $this->assertFalse($acteur->fresh()->hasPermission('gerer_roles_plateforme'));
        $this->assertFalse($acteur->fresh()->hasPermission('consulter_statistiques_plateforme'));

        // Verrou Super Admin au niveau permission individuelle (modèle AssociationAdminController).
        $this->donnerPermission($cible, 'gerer_roles_plateforme', true, true);

        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}/permissions", ['permission_id' => $permRoles, 'autorise' => false])
            ->assertForbidden();
        $this->assertTrue($cible->fresh()->hasPermission('gerer_roles_plateforme'));

        // Le groupe contenant un droit verrouillé est refusé en entier (aucune écriture partielle).
        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}/permissions/groupe", [
                'permission_ids' => [$permRoles, $permStats],
                'autorise' => false,
            ])
            ->assertForbidden();
        $this->assertTrue($cible->fresh()->hasPermission('gerer_roles_plateforme'));
        $this->assertTrue($cible->fresh()->hasPermission('consulter_statistiques_plateforme'));

        // Mais un droit non verrouillé sur le même compte reste modifiable.
        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$cible->id}/permissions", ['permission_id' => $permStats, 'autorise' => false])
            ->assertRedirect();
        $this->assertFalse($cible->fresh()->hasPermission('consulter_statistiques_plateforme'));

        // Un compte non verrouillé (autreCible) peut recevoir gerer_roles_plateforme, et le Super Admin peut ensuite le verrouiller/refuser.
        $this->actingAs($acteur, 'web')
            ->post("/super-admin/platform-admins/{$autreCible->id}/permissions", ['permission_id' => $permRoles, 'autorise' => true])
            ->assertRedirect();
        $this->assertTrue($autreCible->fresh()->hasPermission('gerer_roles_plateforme'));
        $this->assertFalse((bool) DB::table('user_permissions')
            ->where('user_id', $autreCible->id)
            ->where('permission_id', $permRoles)
            ->value('locked_by_superadmin'));

        $this->actingAs($this->superAdmin(), 'web')
            ->post("/super-admin/platform-admins/{$autreCible->id}/permissions", ['permission_id' => $permRoles, 'autorise' => false])
            ->assertRedirect();
        $this->assertFalse($autreCible->fresh()->hasPermission('gerer_roles_plateforme'));

        // Super Admin toujours autorisé à verrouiller ou modifier le droit verrouillé.
        $this->actingAs($this->superAdmin(), 'web')
            ->post("/super-admin/platform-admins/{$cible->id}/permissions", ['permission_id' => $permRoles, 'autorise' => false])
            ->assertRedirect();
        $this->assertFalse($cible->fresh()->hasPermission('gerer_roles_plateforme'));

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $acteur->id,
            'action' => 'modification_permission_platform_admin',
        ]);
    }
}
