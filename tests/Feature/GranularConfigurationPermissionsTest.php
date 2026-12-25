<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Association\Models\ParametrePenalite;
use Tests\TestCase;

class GranularConfigurationPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private int $associationId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association permissions granulaires',
            'statut' => 'en_activite',
        ]);
    }

    private function userWithPermission(string $permission): Users
    {
        $roleName = 'auditeur_'.str_replace('.', '_', $permission);
        $roleId = DB::table('roles')->insertGetId([
            'association_id' => $this->associationId,
            'nom' => $roleName,
            'statut' => true,
            'est_defaut' => false,
        ]);
        $permissionId = DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', $permission)
            ->value('id');

        $this->assertNotNull($permissionId, "La permission {$permission} doit être présente.");

        DB::table('roles_permissions')->insert([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
        ]);

        return Users::create([
            'association_id' => $this->associationId,
            'role_id' => $roleId,
            'name' => $roleName,
            'email' => uniqid($roleName.'-', true).'@example.test',
            'password' => bcrypt('secret'),
            'role' => $roleName,
        ]);
    }

    public function test_activation_et_desactivation_d_un_type_de_piece_sont_des_droits_distincts(): void
    {
        $typeId = DB::table('types_pieces_identite')->insertGetId([
            'association_id' => $this->associationId,
            'code_piece' => 'CARTE_TEST',
            'nom_piece' => 'Carte de test',
            'statut' => false,
        ]);
        $user = $this->userWithPermission('activer_type_piece');

        $this->actingAs($user, 'web')->get('/administration/types-pieces')->assertSuccessful();

        $this->actingAs($user, 'web')
            ->post("/administration/types-pieces/{$typeId}/toggle")
            ->assertRedirect()
            ->assertSessionHas('success', 'Type de pièce activé.');

        $this->assertDatabaseHas('types_pieces_identite', ['id' => $typeId, 'statut' => true]);

        $this->actingAs($user, 'web')
            ->post("/administration/types-pieces/{$typeId}/toggle")
            ->assertForbidden();
    }

    public function test_la_suppression_d_un_type_de_piece_est_limitee_aux_types_personnalises(): void
    {
        $customTypeId = DB::table('types_pieces_identite')->insertGetId([
            'association_id' => $this->associationId,
            'code_piece' => 'CARTE_A_SUPPRIMER',
            'nom_piece' => 'Carte personnalisée',
            'statut' => true,
        ]);
        $globalTypeId = (int) DB::table('types_pieces_identite')
            ->whereNull('association_id')
            ->value('id');
        $user = $this->userWithPermission('supprimer_type_piece');

        $this->actingAs($user, 'web')
            ->post("/administration/types-pieces/{$customTypeId}/supprimer")
            ->assertRedirect()
            ->assertSessionHas('success', 'Type de pièce supprimé.');

        $this->assertDatabaseMissing('types_pieces_identite', ['id' => $customTypeId]);

        $this->actingAs($user, 'web')
            ->post("/administration/types-pieces/{$globalTypeId}/supprimer")
            ->assertForbidden();
    }

    public function test_un_type_de_piece_global_peut_etre_personnalise_par_association(): void
    {
        $type = DB::table('types_pieces_identite')
            ->whereNull('association_id')
            ->first();
        $user = $this->userWithPermission('modifier_type_piece');

        $this->actingAs($user, 'web')
            ->post("/administration/types-pieces/{$type->id}/personnaliser")
            ->assertRedirect()
            ->assertSessionHas('success', 'Une version personnalisée du type de pièce a été créée pour votre association.');

        $customType = DB::table('types_pieces_identite')
            ->where('association_id', $this->associationId)
            ->where('code_piece', $type->code_piece)
            ->first();
        $this->assertNotNull($customType);

        $this->actingAs($user, 'web')
            ->get('/administration/types-pieces')
            ->assertInertia(fn ($page) => $page
                ->where('pieces.0.code_piece', $type->code_piece)
                ->where('pieces.0.peut_modifier', true)
            );
    }

    public function test_modifier_un_parametre_ne_donne_pas_le_droit_de_le_desactiver_ou_supprimer(): void
    {
        $parametreId = DB::table('parametres_penalites')->insertGetId([
            'association_id' => $this->associationId,
            'categorie' => 'action',
            'code' => 'ACTION_TEST',
            'nom' => 'Action de test',
            'autorise_automatique' => false,
            'autorise_manuelle' => true,
            'actif' => true,
        ]);
        $user = $this->userWithPermission('modifier_parametre_penalite');

        $this->actingAs($user, 'web')->get('/administration/parametres-penalites')->assertSuccessful();

        $this->actingAs($user, 'web')
            ->post("/administration/parametres-penalites/{$parametreId}", [
                'categorie' => 'action',
                'code' => 'ACTION_TEST',
                'nom' => 'Action modifiée',
                'autorise_automatique' => false,
                'autorise_manuelle' => true,
                'actif' => false,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Paramètre de pénalité mis à jour.');

        $this->assertDatabaseHas('parametres_penalites', ['id' => $parametreId, 'actif' => true]);

        $this->actingAs($user, 'web')
            ->post("/administration/parametres-penalites/{$parametreId}/toggle")
            ->assertForbidden();

        $this->actingAs($user, 'web')
            ->post("/administration/parametres-penalites/{$parametreId}/supprimer")
            ->assertForbidden();
    }

    public function test_un_parametre_global_peut_etre_personnalise_par_association(): void
    {
        $parametre = DB::table('parametres_penalites')
            ->whereNull('association_id')
            ->where('categorie', 'action')
            ->first();
        $user = $this->userWithPermission('modifier_parametre_penalite');

        $this->actingAs($user, 'web')
            ->post("/administration/parametres-penalites/{$parametre->id}/personnaliser")
            ->assertRedirect()
            ->assertSessionHas('success', 'Une version personnalisée du paramètre a été créée pour votre association.');

        $custom = ParametrePenalite::withoutGlobalScopes()
            ->where('association_id', $this->associationId)
            ->where('categorie', $parametre->categorie)
            ->where('code', $parametre->code)
            ->firstOrFail();

        $visible = ParametrePenalite::visiblesPour($this->associationId)
            ->where('categorie', $parametre->categorie)
            ->where('code', $parametre->code)
            ->firstOrFail();

        $this->assertSame($custom->id, $visible->id);
    }

    public function test_activation_et_desactivation_d_une_regle_sont_des_droits_distincts(): void
    {
        $params = DB::table('parametres_penalites')
            ->whereNull('association_id')
            ->whereIn('categorie', ['action', 'condition', 'mode'])
            ->get()
            ->keyBy('categorie');
        $ruleId = DB::table('regles_penalites')->insertGetId([
            'association_id' => $this->associationId,
            'nom' => 'Règle test',
            'action_parametre_id' => $params['action']->id,
            'condition_parametre_id' => $params['condition']->id,
            'mode_parametre_id' => $params['mode']->id,
            'valeur' => 100,
            'actif' => false,
        ]);
        $modifier = $this->userWithPermission('modifier_regle_penalite');
        $user = $this->userWithPermission('activer_regle_penalite');
        $this->assertTrue($user->hasPermission('activer_regle_penalite'));

        $this->actingAs($modifier, 'web')->get('/administration/penalites-regles')->assertSuccessful();

        $this->actingAs($modifier, 'web')
            ->post("/administration/penalites-regles/{$ruleId}", [
                'nom' => 'Règle test modifiée',
                'action_parametre_id' => $params['action']->id,
                'condition_parametre_id' => $params['condition']->id,
                'mode_parametre_id' => $params['mode']->id,
                'valeur' => 100,
                'actif' => true,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Règle de pénalité mise à jour.');

        $this->assertDatabaseHas('regles_penalites', ['id' => $ruleId, 'actif' => false]);

        $this->actingAs($modifier, 'web')
            ->post("/administration/penalites-regles/{$ruleId}/toggle")
            ->assertForbidden();

        $this->actingAs($user, 'web')
            ->post("/administration/penalites-regles/{$ruleId}/toggle")
            ->assertRedirect()
            ->assertSessionHas('success', 'Règle activée.');

        $this->assertDatabaseHas('regles_penalites', ['id' => $ruleId, 'actif' => true]);

        $this->actingAs($user, 'web')
            ->post("/administration/penalites-regles/{$ruleId}/toggle")
            ->assertForbidden();
    }

    public function test_la_route_de_suppression_des_regles_de_penalites_n_existe_plus(): void
    {
        $this->assertFalse(
            app('router')->has('admin.penalites-regles.destroy')
        );
    }

    public function test_la_migration_expose_les_actions_dans_leurs_groupes_et_preserve_les_droits_existants(): void
    {
        $rolePermissions = [
            'modifier_type_piece' => ['activer_type_piece', 'desactiver_type_piece'],
            'parametre_penalite.gerer' => [
                'creer_parametre_penalite',
                'modifier_parametre_penalite',
                'activer_parametre_penalite',
                'desactiver_parametre_penalite',
                'supprimer_parametre_penalite',
            ],
            'regle_penalite.gerer' => [
                'creer_regle_penalite',
                'modifier_regle_penalite',
                'activer_regle_penalite',
                'desactiver_regle_penalite',
            ],
        ];
        $roles = [];

        foreach ($rolePermissions as $legacyPermission => $expectedPermissions) {
            $roleId = DB::table('roles')->insertGetId([
                'association_id' => $this->associationId,
                'nom' => 'legacy_'.str_replace('.', '_', $legacyPermission),
                'statut' => true,
                'est_defaut' => false,
            ]);
            $legacyPermissionId = DB::table('permissions')
                ->whereNull('association_id')
                ->where('nom', $legacyPermission)
                ->value('id');
            DB::table('roles_permissions')->insert([
                'role_id' => $roleId,
                'permission_id' => $legacyPermissionId,
            ]);
            $roles[$roleId] = $expectedPermissions;
        }

        $migration = require base_path('Modules/Gestionnaire/database/migrations/2026_12_20_170000_seed_granular_configuration_permissions.php');
        $migration->up();

        foreach ($roles as $roleId => $expectedPermissions) {
            $grantedPermissions = DB::table('roles_permissions')
                ->join('permissions', 'permissions.id', '=', 'roles_permissions.permission_id')
                ->where('roles_permissions.role_id', $roleId)
                ->whereIn('permissions.nom', $expectedPermissions)
                ->pluck('permissions.nom')
                ->all();

            $this->assertEqualsCanonicalizing($expectedPermissions, $grantedPermissions);
        }

        $this->assertSame(
            'parametrage',
            DB::table('permissions')->where('nom', 'activer_type_piece')->whereNull('association_id')->value('groupe')
        );
        $this->assertSame(
            'penalites',
            DB::table('permissions')->where('nom', 'modifier_regle_penalite')->whereNull('association_id')->value('groupe')
        );
    }
}
