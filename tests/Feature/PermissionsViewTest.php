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

    public function test_un_auditeur_sans_droit_cycle_voit_le_dashboard_sans_donnees_cycle(): void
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

        // Le tableau de bord reste accessible, mais sans aucune donnée de cycle
        // ni bandeau "Ouvrir le tableau matriciel".
        $this->actingAs($auditeur, 'web')
            ->get('/dashboard')
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('canViewCycles', false)
                ->where('cycle', null)
                ->where('availableCycles', [])
            );
        $this->actingAs($auditeur, 'web')->get('/cycles')->assertForbidden();
        $this->actingAs($auditeur, 'web')->get("/cycles/{$cycleId}/tableau")->assertForbidden();

        // Il conserve l'accès aux écrans qu'il peut consulter.
        $this->actingAs($auditeur, 'web')->get('/membres')->assertSuccessful();

        $this->assertSame('/membres', $auditeur->homePath());
    }

    public function test_un_role_ayant_voir_cycles_accede_au_tableau_de_bord(): void
    {
        $gestionnaire = $this->createUserWithRole('responsable_operations', ['voir_cycles', 'voir_membres']);

        $this->actingAs($gestionnaire, 'web')
            ->get('/dashboard')
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('canViewCycles', true)
            );
        // Le droit "voir_cycles" mène directement à la liste des cycles.
        $this->assertSame('/cycles', $gestionnaire->homePath());
    }

    public function test_la_page_roles_s_affiche_pour_l_administrateur_de_l_association(): void
    {
        $admin = $this->createUserWithRole('administrateur', []);

        $this->actingAs($admin, 'web')->get('/administration/roles')->assertSuccessful();
    }

    public function test_les_roles_locaux_et_de_base_de_meme_nom_sont_visibles_separement(): void
    {
        $admin = $this->createUserWithRole('gestionnaire', []);
        $globalRoleId = (int) DB::table('roles')
            ->whereNull('association_id')
            ->where('nom', 'gestionnaire')
            ->value('id');

        $this->actingAs($admin, 'web')
            ->get('/administration/roles')
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->has('roles', 4)
                ->where('roles.0.nom', 'gestionnaire')
                ->where('roles.0.is_global', false)
                ->where('roles.2.nom', 'gestionnaire')
                ->where('roles.2.is_global', true)
                ->where('roles.2.id', $globalRoleId)
            );

        $this->actingAs($admin, 'web')
            ->get('/utilisateurs')
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->where('roles.0.id', (int) $admin->role_id)
                ->where('roles.2.id', $globalRoleId)
            );
    }

    public function test_la_personnalisation_des_roles_est_protegee_par_sa_permission_dediee(): void
    {
        $viewer = $this->createUserWithRole('lecteur_roles', ['voir_roles']);
        $customizer = $this->createUserWithRole('personnaliseur_roles', ['voir_roles', 'personnaliser_role']);
        $globalRoleId = DB::table('roles')->insertGetId([
            'association_id' => null,
            'nom' => 'lecteur_base',
            'statut' => true,
            'est_defaut' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $permissionId = (int) DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'voir_membres')
            ->value('id');

        $this->actingAs($viewer, 'web')
            ->get('/administration/roles')
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page->where('canCustomizeRoles', false));

        $this->actingAs($viewer, 'web')
            ->post("/administration/roles/base/{$globalRoleId}/permissions", [
                'permission_ids' => [$permissionId],
            ])
            ->assertForbidden();

        $this->actingAs($customizer, 'web')
            ->get('/administration/roles')
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canCustomizeRoles', true)
                ->where('canManageRoles', false));

        $this->actingAs($customizer, 'web')
            ->post("/administration/roles/base/{$globalRoleId}/permissions", [
                'permission_ids' => [$permissionId],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('association_role_settings', [
            'association_id' => $this->associationId,
            'role_id' => $globalRoleId,
            'permissions_customized' => true,
        ]);
    }

    public function test_les_roles_locaux_par_defaut_sont_consolides_et_leurs_droits_personnalises_sont_conserves(): void
    {
        $permissionIds = DB::table('permissions')
            ->whereNull('association_id')
            ->whereIn('nom', ['voir_membres', 'voir_cycles'])
            ->pluck('id', 'nom');
        $this->assertCount(2, $permissionIds);

        $localPermissionIds = [];
        foreach (['voir_membres', 'voir_cycles'] as $name) {
            $globalPermission = DB::table('permissions')->where('id', $permissionIds[$name])->first();
            $localPermissionIds[$name] = DB::table('permissions')->insertGetId([
                'association_id' => $this->associationId,
                'nom' => $name,
                'description' => $globalPermission->description,
                'groupe' => $globalPermission->groupe,
                'est_defaut' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $baseRoleId = DB::table('roles')->insertGetId([
            'association_id' => null,
            'nom' => 'gestionnaire',
            'description' => 'Gestionnaire des cycles et des membres',
            'statut' => true,
            'est_defaut' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $localRoleId = DB::table('roles')->insertGetId([
            'association_id' => $this->associationId,
            'nom' => 'gestionnaire',
            'description' => 'Gestionnaire des cycles et des membres',
            'statut' => true,
            'est_defaut' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('roles_permissions')->insert([
            [
                'role_id' => $baseRoleId,
                'permission_id' => $permissionIds['voir_membres'],
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'role_id' => $localRoleId,
                'permission_id' => $localPermissionIds['voir_membres'],
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'role_id' => $localRoleId,
                'permission_id' => $localPermissionIds['voir_cycles'],
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        $user = Users::create([
            'association_id' => $this->associationId,
            'role_id' => $localRoleId,
            'name' => 'Gestionnaire Test',
            'email' => 'gestionnaire-consolide@example.test',
            'password' => bcrypt('secret'),
            'role' => 'gestionnaire',
        ]);

        $migration = require base_path('Modules/Gestionnaire/database/migrations/2026_12_20_183000_collapse_default_association_roles.php');
        $migration->up();

        $this->assertSame($baseRoleId, (int) $user->fresh()->role_id);
        $this->assertNotNull(DB::table('roles')->where('id', $localRoleId)->value('deleted_at'));
        $this->assertDatabaseHas('association_role_settings', [
            'association_id' => $this->associationId,
            'role_id' => $baseRoleId,
            'permissions_customized' => true,
        ]);
        $this->assertTrue($user->fresh()->hasPermission('voir_cycles'));
    }

    public function test_un_role_de_base_peut_etre_desactive_uniquement_pour_une_association(): void
    {
        $admin = $this->createUserWithRole('administrateur', []);
        $globalRoleId = DB::table('roles')->insertGetId([
            'association_id' => null,
            'nom' => 'lecteur_base',
            'statut' => true,
            'est_defaut' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $target = Users::create([
            'association_id' => $this->associationId,
            'role_id' => $globalRoleId,
            'name' => 'Lecteur',
            'email' => 'lecteur@example.test',
            'password' => bcrypt('secret'),
            'role' => 'lecteur_base',
        ]);

        $this->assertSame($globalRoleId, $target->effectiveRole()->id);

        $this->actingAs($admin, 'web')
            ->post("/administration/roles/base/{$globalRoleId}/toggle")
            ->assertRedirect();

        $this->assertDatabaseHas('roles', ['id' => $globalRoleId, 'statut' => true]);
        $this->assertDatabaseHas('association_role_settings', [
            'association_id' => $this->associationId,
            'role_id' => $globalRoleId,
            'actif' => false,
        ]);
        $this->assertNull($target->fresh()->effectiveRole());

        $this->actingAs($admin, 'web')
            ->post("/utilisateurs/{$target->id}/role", ['role_id' => $globalRoleId])
            ->assertSessionHas('error');
    }

    public function test_une_association_peut_personnaliser_puis_restaurer_les_permissions_d_un_role_de_base(): void
    {
        $admin = $this->createUserWithRole('administrateur', []);
        $permissionIds = DB::table('permissions')
            ->whereNull('association_id')
            ->whereIn('nom', ['voir_membres', 'voir_cycles'])
            ->pluck('id', 'nom');
        $this->assertCount(2, $permissionIds);

        $globalRoleId = DB::table('roles')->insertGetId([
            'association_id' => null,
            'nom' => 'lecteur_base',
            'statut' => true,
            'est_defaut' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('roles_permissions')->insert([
            [
                'role_id' => $globalRoleId,
                'permission_id' => $permissionIds['voir_membres'],
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'role_id' => $globalRoleId,
                'permission_id' => $permissionIds['voir_cycles'],
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        $target = Users::create([
            'association_id' => $this->associationId,
            'role_id' => $globalRoleId,
            'name' => 'Lecteur Base',
            'email' => 'lecteur-base@example.test',
            'password' => bcrypt('secret'),
            'role' => 'lecteur_base',
        ]);

        $this->assertTrue($target->hasPermission('voir_membres'));
        $this->assertTrue($target->hasPermission('voir_cycles'));

        $this->actingAs($admin, 'web')
            ->post("/administration/roles/base/{$globalRoleId}/permissions", [
                'permission_ids' => [$permissionIds['voir_membres']],
            ])
            ->assertRedirect();

        $target->refresh();
        $this->assertTrue($target->hasPermission('voir_membres'));
        $this->assertFalse($target->hasPermission('voir_cycles'));
        $this->assertDatabaseHas('roles_permissions', [
            'role_id' => $globalRoleId,
            'permission_id' => $permissionIds['voir_cycles'],
        ]);

        $this->actingAs($admin, 'web')
            ->post("/administration/roles/base/{$globalRoleId}/permissions/reset")
            ->assertRedirect();

        $target->refresh();
        $this->assertTrue($target->hasPermission('voir_cycles'));
        $this->assertDatabaseHas('association_role_settings', [
            'association_id' => $this->associationId,
            'role_id' => $globalRoleId,
            'permissions_customized' => false,
        ]);
    }

    public function test_la_creation_d_un_role_global_reste_globale_en_mode_association_et_affiche_un_message_utf8(): void
    {
        $superAdmin = Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Admin',
            'email' => 'superadmin-roles@example.test',
            'password' => bcrypt('secret'),
            'role' => 'superadmin',
        ]);

        $this->actingAs($superAdmin, 'web')
            ->withSession(['active_association_id' => $this->associationId])
            ->post('/super-admin/roles', ['nom' => 'auditeur_global'])
            ->assertRedirect()
            ->assertSessionHas('success', 'Rôle global créé avec succès.');

        $this->assertDatabaseHas('roles', [
            'association_id' => null,
            'nom' => 'auditeur_global',
        ]);
    }

    public function test_la_page_de_permissions_individuelles_expose_les_droits_du_role(): void
    {
        $admin = $this->createUserWithRole('administrateur', []);
        $gestionnaire = $this->createUserWithRole('responsable_operations', ['voir_membres']);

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
        $gestionnaire = $this->createUserWithRole('responsable_operations', ['voir_membres', 'voir_cycles']);

        // Suspendre le rôle dynamique.
        DB::table('roles')->where('id', $gestionnaire->role_id)->update(['statut' => false]);
        $gestionnaire->refresh();

        $this->assertFalse(AccountStatus::isRoleAllowed($gestionnaire));
        $this->actingAs($gestionnaire, 'web')->get('/membres')->assertRedirect('/login');
    }

    public function test_le_statut_d_un_membre_se_change_avec_la_permission_modifier_membre(): void
    {
        $gestionnaire = $this->createUserWithRole('responsable_operations', ['voir_membres', 'modifier_membre']);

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

    public function test_un_statut_global_desactive_est_masque_et_refuse_a_la_creation_dun_membre(): void
    {
        $gestionnaire = $this->createUserWithRole('responsable_operations', ['creer_membre']);

        DB::table('statuts_membres')->insert([
            [
                'association_id' => null,
                'code_statut' => 'global_suspendu_test',
                'description_statut' => 'Statut suspendu par la plateforme',
                'est_defaut' => true,
                'actif' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'association_id' => $this->associationId,
                'code_statut' => 'global_suspendu_test',
                'description_statut' => 'Copie locale encore active',
                'est_defaut' => false,
                'actif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        $statutLocalId = (int) DB::table('statuts_membres')
            ->where('association_id', $this->associationId)
            ->where('code_statut', 'global_suspendu_test')
            ->value('id');

        $this->actingAs($gestionnaire, 'web')
            ->get('/members/create')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Membres/Create')
                ->where('statuts', fn ($statuts) => collect($statuts)->every(
                    fn ($statut) => data_get($statut, 'code_statut') !== 'global_suspendu_test'
                )));

        $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'Test',
                'prenom' => 'Membre',
                'email' => 'membre-statut-desactive@example.test',
                'telephone' => '0102030499',
                'adresse' => 'Adresse de test',
                'date_adhesion' => '2026-01-01',
                'statut_id' => $statutLocalId,
            ])
            ->assertSessionHasErrors('statut_id');
    }

    public function test_les_formulaires_membre_n_affichent_qu_un_type_de_piece_par_code(): void
    {
        $gestionnaire = $this->createUserWithRole('responsable_operations', ['creer_membre', 'modifier_membre']);
        $codePiece = 'PIECE_DUPLIQUEE_TEST';

        DB::table('types_pieces_identite')->insert([
            [
                'association_id' => null,
                'code_piece' => $codePiece,
                'nom_piece' => 'Type global',
                'statut' => true,
            ],
            [
                'association_id' => $this->associationId,
                'code_piece' => $codePiece,
                'nom_piece' => 'Type personnalisé',
                'statut' => true,
            ],
        ]);
        $typeLocalId = (int) DB::table('types_pieces_identite')
            ->where('association_id', $this->associationId)
            ->where('code_piece', $codePiece)
            ->value('id');
        $member = members::create([
            'association_id' => $this->associationId,
            'nom' => 'Membre',
            'prenom' => 'Test',
            'telephone' => '0102030498',
            'adresse' => 'Adresse de test',
            'date_adhesion' => '2026-01-01',
            'statut' => 'actif',
        ]);
        $pieceUniqueEtLocale = fn ($typesPieces) => collect($typesPieces)
            ->where('code_piece', $codePiece)
            ->count() === 1
            && (int) data_get(
                collect($typesPieces)->firstWhere('code_piece', $codePiece),
                'id'
            ) === $typeLocalId;

        $this->actingAs($gestionnaire, 'web')
            ->get('/members/create')
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Membres/Create')
                ->where('typesPieces', $pieceUniqueEtLocale));

        $this->actingAs($gestionnaire, 'web')
            ->get("/members/{$member->id}/edit")
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Membres/Edit')
                ->where('typesPieces', $pieceUniqueEtLocale));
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

    public function test_les_parametres_de_creation_d_un_cycle_sont_consultables_en_lecture_seule(): void
    {
        $lecteur = $this->createUserWithRole('lecteur_parametres', ['voir_parametres_cycle']);

        $cycleId = Cycle::create([
            'association_id' => $this->associationId,
            'libelle' => 'Cycle consultation',
            'montant_cotisation' => 10000,
            'montant_caution' => 5000,
            'montant_penalite' => 1000,
            'periodicite' => 'mensuelle',
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-12-31',
            'statut' => 'actif',
            'createur_id' => $lecteur->id,
        ])->id;

        $this->actingAs($lecteur, 'web')
            ->get("/cycles/{$cycleId}/parametres")
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cycles/Create')
                ->where('readOnly', true)
                ->where('cycle.id', $cycleId)
            );

        // La permission de consultation ne permet ni création ni modification.
        $this->actingAs($lecteur, 'web')->post('/cycles', [])->assertForbidden();
        $this->actingAs($lecteur, 'web')->put("/cycles/{$cycleId}", [])->assertForbidden();
    }

    public function test_un_droit_revoque_par_le_superadmin_ne_peut_pas_etre_redonne_par_l_admin_de_l_association(): void
    {
        $admin = $this->createUserWithRole('administrateur', ['voir_membres', 'modifier_membre']);
        $superAdmin = Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Admin',
            'email' => 'superadmin@example.test',
            'password' => bcrypt('secret'),
            'role' => 'superadmin',
        ]);

        $permissionId = (int) DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'modifier_membre')
            ->value('id');

        if ($permissionId === 0) {
            $permissionId = (int) DB::table('permissions')->insertGetId([
                'association_id' => null,
                'nom' => 'modifier_membre',
                'description' => 'Modifier un membre',
                'groupe' => 'membres',
                'est_defaut' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $url = "/administration/utilisateurs/{$admin->id}/permissions";
        $session = ['active_association_id' => $this->associationId];

        // Le superadministrateur révoque le droit en mode administration d'association.
        $this->actingAs($superAdmin, 'web')->withSession($session)
            ->post($url, ['permission_id' => $permissionId, 'autorise' => false])
            ->assertRedirect();

        $this->assertFalse($admin->fresh()->hasPermission('modifier_membre'));

        // L'administrateur de l'association ne peut pas se le redonner.
        $this->actingAs($admin, 'web')
            ->post($url, ['permission_id' => $permissionId, 'autorise' => true])
            ->assertForbidden();
        $this->assertFalse($admin->fresh()->hasPermission('modifier_membre'));

        // Seul le superadministrateur peut le restituer.
        $this->actingAs($superAdmin, 'web')->withSession($session)
            ->post($url, ['permission_id' => $permissionId, 'autorise' => true])
            ->assertRedirect();
        $this->assertTrue($admin->fresh()->hasPermission('modifier_membre'));
    }

    public function test_un_admin_ne_peut_pas_se_redonner_un_droit_qu_il_a_lui_meme_revoque(): void
    {
        $admin = $this->createUserWithRole('administrateur', ['modifier_membre']);
        $superAdmin = Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Admin',
            'email' => 'superadmin@example.test',
            'password' => bcrypt('secret'),
            'role' => 'superadmin',
        ]);

        $permissionId = (int) DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'modifier_membre')
            ->value('id');

        if ($permissionId === 0) {
            $permissionId = (int) DB::table('permissions')->insertGetId([
                'association_id' => null,
                'nom' => 'modifier_membre',
                'description' => 'Modifier un membre',
                'groupe' => 'membres',
                'est_defaut' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $url = "/administration/utilisateurs/{$admin->id}/permissions";

        // Un administrateur (gestionnaire) ne peut jamais modifier ses propres permissions.
        $this->actingAs($admin, 'web')
            ->post($url, ['permission_id' => $permissionId, 'autorise' => false])
            ->assertForbidden();

        // Le superadmin révoque et verrouille le droit : l'admin ne peut pas se le restituer.
        $this->actingAs($superAdmin, 'web')->withSession(['active_association_id' => $this->associationId])
            ->post($url, ['permission_id' => $permissionId, 'autorise' => false])
            ->assertRedirect();

        $this->assertFalse($admin->fresh()->hasPermission('modifier_membre'));
        $this->assertDatabaseHas('user_permissions', [
            'user_id' => $admin->id,
            'permission_id' => $permissionId,
            'autorise' => false,
            'locked_by_superadmin' => true,
        ]);

        $this->actingAs($admin, 'web')
            ->post($url, ['permission_id' => $permissionId, 'autorise' => true])
            ->assertForbidden();
        $this->assertFalse($admin->fresh()->hasPermission('modifier_membre'));

        $this->actingAs($superAdmin, 'web')->withSession(['active_association_id' => $this->associationId])
            ->post($url, ['permission_id' => $permissionId, 'autorise' => true])
            ->assertRedirect();
        $this->assertTrue($admin->fresh()->hasPermission('modifier_membre'));
    }

    public function test_le_statut_d_un_utilisateur_se_change_avec_la_permission_modifier_utilisateur(): void
    {
        $gestionnaire = $this->createUserWithRole('responsable_operations', ['voir_utilisateurs', 'modifier_utilisateur']);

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
            'role' => 'responsable_operations',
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
            'role' => 'responsable_operations',
        ]);

        $this->actingAs($auditeur, 'web')
            ->post("/utilisateurs/{$target->id}/statut", ['statut_id' => $statutId])
            ->assertForbidden();

        $this->assertNull($target->fresh()->statut_id);
    }
}
