<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UtiliserCautionTest extends TestCase
{
    use RefreshDatabase;

    private int $associationId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Caution',
            'statut' => 'en_activite',
        ]);
    }

    private function createUserWithPermission(string $permissionName): Users
    {
        $roleId = DB::table('roles')->insertGetId([
            'association_id' => $this->associationId,
            'nom' => 'tresorier',
            'statut' => true,
            'est_defaut' => false,
        ]);

        $permissionId = (int) DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', $permissionName)
            ->value('id');

        DB::table('roles_permissions')->insert([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
        ]);

        return Users::create([
            'association_id' => $this->associationId,
            'role_id' => $roleId,
            'name' => 'Tresorier Test',
            'email' => 'tresorier.caution@example.test',
            'password' => bcrypt('secret'),
            'role' => 'tresorier',
        ]);
    }

    /**
     * @return array{cotisation_id:int,member_id:int,cycle_id:int}
     */
    private function createCotisation(int $montantAttendu = 10000, int $montantPaye = 0, string $statut = 'en_retard'): array
    {
        $createurId = DB::table('users')->value('id') ?? Users::create([
            'association_id' => $this->associationId,
            'name' => 'Createur Cycle',
            'email' => 'createur.cycle@example.test',
            'password' => bcrypt('secret'),
            'role' => 'gestionnaire',
        ])->id;

        $cycleId = DB::table('cycles')->insertGetId([
            'association_id' => $this->associationId,
            'libelle' => 'Cycle caution',
            'montant_cotisation' => $montantAttendu,
            'periodicite' => 'mensuelle',
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-12-31',
            'statut' => 'actif',
            'createur_id' => $createurId,
        ]);

        $memberId = DB::table('members')->insertGetId([
            'association_id' => $this->associationId,
            'nom' => 'Membre',
            'prenom' => 'Jean',
            'telephone' => '0700000002',
            'adresse' => 'Rue test',
            'date_adhesion' => '2026-01-01',
            'statut' => 'actif',
        ]);

        $tourId = DB::table('tours')->insertGetId([
            'cycle_id' => $cycleId,
            'numero' => 1,
            'date_prevue' => '2026-02-01',
            'statut' => 'ouvert',
        ]);

        $cotisationId = DB::table('cotisations')->insertGetId([
            'association_id' => $this->associationId,
            'tour_id' => $tourId,
            'membre_id' => $memberId,
            'montant_attendu' => $montantAttendu,
            'montant_paye' => $montantPaye,
            'statut' => $statut,
        ]);

        return [
            'cotisation_id' => $cotisationId,
            'member_id' => $memberId,
            'cycle_id' => $cycleId,
        ];
    }

    private function createCaution(int $memberId, int $cycleId, float $montantInitial, float $montantRestant, string $statut = 'active'): int
    {
        return DB::table('cautions')->insertGetId([
            'association_id' => $this->associationId,
            'member_id' => $memberId,
            'cycle_id' => $cycleId,
            'montant_initial' => $montantInitial,
            'montant_restant' => $montantRestant,
            'date_depot' => '2026-01-01',
            'statut' => $statut,
        ]);
    }

    public function test_utiliser_caution_couvre_une_cotisation_impayee_et_enregistre_la_trace(): void
    {
        $user = $this->createUserWithPermission('utiliser_caution');
        $ctx = $this->createCotisation(10000, 0, 'en_retard');
        $cautionId = $this->createCaution($ctx['member_id'], $ctx['cycle_id'], 15000, 15000, 'active');

        $this->actingAs($user, 'web')
            ->post("/cotisations/{$ctx['cotisation_id']}/utiliser-caution")
            ->assertRedirect()
            ->assertSessionHas('success');

        $cotisation = DB::table('cotisations')->where('id', $ctx['cotisation_id'])->first();
        $this->assertSame(10000.0, (float) $cotisation->montant_paye);
        $this->assertSame('couverte_par_caution', $cotisation->statut);

        $caution = DB::table('cautions')->where('id', $cautionId)->first();
        $this->assertSame(5000.0, (float) $caution->montant_restant);
        $this->assertSame('partiellement_utilisee', $caution->statut);

        $this->assertDatabaseHas('utilisations_caution', [
            'association_id' => $this->associationId,
            'caution_id' => $cautionId,
            'cotisation_id' => $ctx['cotisation_id'],
            'montant_utilise' => 10000.00,
            'valide_par' => $user->id,
        ]);

        $this->assertDatabaseHas('notifications', [
            'association_id' => $this->associationId,
            'member_id' => $ctx['member_id'],
            'type' => 'utilisation_caution',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'association_id' => $this->associationId,
            'user_id' => $user->id,
            'action' => 'utilisation_caution',
            'model_type' => 'UtilisationCaution',
        ]);

        $this->assertSame(0, DB::table('paiements')->where('cotisation_id', $ctx['cotisation_id'])->count());
    }

    public function test_utiliser_caution_ne_preleve_pas_plus_que_le_solde_disponible(): void
    {
        $user = $this->createUserWithPermission('utiliser_caution');
        $ctx = $this->createCotisation(10000, 0, 'en_retard');
        $cautionId = $this->createCaution($ctx['member_id'], $ctx['cycle_id'], 3000, 3000, 'active');

        $this->actingAs($user, 'web')
            ->post("/cotisations/{$ctx['cotisation_id']}/utiliser-caution")
            ->assertRedirect()
            ->assertSessionHas('success');

        $cotisation = DB::table('cotisations')->where('id', $ctx['cotisation_id'])->first();
        $this->assertSame(3000.0, (float) $cotisation->montant_paye);
        $this->assertSame('partielle', $cotisation->statut);

        $caution = DB::table('cautions')->where('id', $cautionId)->first();
        $this->assertSame(0.0, (float) $caution->montant_restant);
        $this->assertSame('utilisee', $caution->statut);

        $this->assertDatabaseHas('utilisations_caution', [
            'caution_id' => $cautionId,
            'cotisation_id' => $ctx['cotisation_id'],
            'montant_utilise' => 3000.00,
        ]);
    }

    public function test_utiliser_caution_est_refuse_sans_permission(): void
    {
        $user = Users::create([
            'association_id' => $this->associationId,
            'name' => 'Sans perm',
            'email' => 'noperm@example.test',
            'password' => bcrypt('secret'),
            'role' => 'auditeur',
        ]);
        $ctx = $this->createCotisation(10000, 0, 'en_retard');
        $this->createCaution($ctx['member_id'], $ctx['cycle_id'], 15000, 15000, 'active');

        $this->actingAs($user, 'web')
            ->post("/cotisations/{$ctx['cotisation_id']}/utiliser-caution")
            ->assertForbidden();

        $cotisation = DB::table('cotisations')->where('id', $ctx['cotisation_id'])->first();
        $this->assertSame(0.0, (float) $cotisation->montant_paye);
        $this->assertSame('en_retard', $cotisation->statut);
        $this->assertSame(0, DB::table('utilisations_caution')->count());
    }

    public function test_utiliser_caution_echoue_sans_solde_disponible_et_ne_modifie_rien(): void
    {
        $user = $this->createUserWithPermission('utiliser_caution');
        $ctx = $this->createCotisation(10000, 0, 'en_retard');
        $this->createCaution($ctx['member_id'], $ctx['cycle_id'], 5000, 0, 'utilisee');

        $this->actingAs($user, 'web')
            ->post("/cotisations/{$ctx['cotisation_id']}/utiliser-caution")
            ->assertRedirect()
            ->assertSessionHas('error');

        $cotisation = DB::table('cotisations')->where('id', $ctx['cotisation_id'])->first();
        $this->assertSame(0.0, (float) $cotisation->montant_paye);
        $this->assertSame('en_retard', $cotisation->statut);
        $this->assertSame(0, DB::table('utilisations_caution')->count());
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'utilisation_caution')->count());
    }

    public function test_utiliser_caution_refuse_si_cotisation_deja_soldee(): void
    {
        $user = $this->createUserWithPermission('utiliser_caution');
        $ctx = $this->createCotisation(10000, 10000, 'payee');
        $cautionId = $this->createCaution($ctx['member_id'], $ctx['cycle_id'], 15000, 15000, 'active');

        $this->actingAs($user, 'web')
            ->post("/cotisations/{$ctx['cotisation_id']}/utiliser-caution")
            ->assertRedirect()
            ->assertSessionHas('error');

        $caution = DB::table('cautions')->where('id', $cautionId)->first();
        $this->assertSame(15000.0, (float) $caution->montant_restant);
        $this->assertSame(0, DB::table('utilisations_caution')->count());
    }
}
