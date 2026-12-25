<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PaiementPartielTest extends TestCase
{
    use RefreshDatabase;

    private int $associationId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Paiement Partiel',
            'statut' => 'en_activite',
        ]);
    }

    private function createUserWithPermission(string $permissionName): Users
    {
        $roleId = DB::table('roles')->insertGetId([
            'association_id' => $this->associationId,
            'nom' => 'responsable_operations',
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
            'name' => 'Gestionnaire Paiement',
            'email' => 'gestionnaire.paiement@example.test',
            'password' => bcrypt('secret'),
            'role' => 'responsable_operations',
        ]);
    }

    private function createCotisation(int $montantAttendu = 10000): int
    {
        $cycleId = DB::table('cycles')->insertGetId([
            'association_id' => $this->associationId,
            'libelle' => 'Cycle paiement partiel',
            'montant_cotisation' => $montantAttendu,
            'periodicite' => 'mensuelle',
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-12-31',
            'statut' => 'actif',
            'createur_id' => DB::table('users')->value('id'),
        ]);

        $memberId = DB::table('members')->insertGetId([
            'association_id' => $this->associationId,
            'nom' => 'Payeur',
            'prenom' => 'Paul',
            'telephone' => '0700000001',
            'adresse' => 'Rue de test',
            'date_adhesion' => '2026-01-01',
            'statut' => 'actif',
        ]);

        $tourId = DB::table('tours')->insertGetId([
            'cycle_id' => $cycleId,
            'numero' => 1,
            'date_prevue' => '2026-02-01',
            'statut' => 'ouvert',
        ]);

        return DB::table('cotisations')->insertGetId([
            'association_id' => $this->associationId,
            'tour_id' => $tourId,
            'membre_id' => $memberId,
            'montant_attendu' => $montantAttendu,
            'montant_paye' => 0,
            'statut' => 'en_attente',
        ]);
    }

    public function test_un_paiement_partiel_laisse_la_cotisation_partielle_et_conserve_le_reste_du(): void
    {
        $gestionnaire = $this->createUserWithPermission('enregistrer_paiement_manuel');
        $cotisationId = $this->createCotisation(10000);

        // Premier versement partiel : 4 000 sur 10 000.
        $this->actingAs($gestionnaire, 'web')
            ->post('/paiements', [
                'cotisation_id' => $cotisationId,
                'montant' => 4000,
            ])
            ->assertRedirect();

        $cotisation = DB::table('cotisations')->where('id', $cotisationId)->first();
        $this->assertSame(4000.0, (float) $cotisation->montant_paye);
        $this->assertSame('partielle', $cotisation->statut);

        // Deuxième versement partiel : 3 000 => 7 000 payés, 3 000 restants.
        $this->actingAs($gestionnaire, 'web')
            ->post('/paiements', [
                'cotisation_id' => $cotisationId,
                'montant' => 3000,
            ])
            ->assertRedirect();

        $cotisation = DB::table('cotisations')->where('id', $cotisationId)->first();
        $this->assertSame(7000.0, (float) $cotisation->montant_paye);
        $this->assertSame('partielle', $cotisation->statut);
        $this->assertSame(3000.0, 10000.0 - (float) $cotisation->montant_paye);

        // Dernier versement : le reste dû solde la cotisation.
        $this->actingAs($gestionnaire, 'web')
            ->post('/paiements', [
                'cotisation_id' => $cotisationId,
                'montant' => 3000,
            ])
            ->assertRedirect();

        $cotisation = DB::table('cotisations')->where('id', $cotisationId)->first();
        $this->assertSame(10000.0, (float) $cotisation->montant_paye);
        $this->assertSame('payee', $cotisation->statut);

        $this->assertSame(3, DB::table('paiements')->where('cotisation_id', $cotisationId)->count());
    }

    public function test_un_paiement_superieur_au_reste_du_est_refuse(): void
    {
        $gestionnaire = $this->createUserWithPermission('enregistrer_paiement_manuel');
        $cotisationId = $this->createCotisation(10000);

        $this->actingAs($gestionnaire, 'web')
            ->post('/paiements', [
                'cotisation_id' => $cotisationId,
                'montant' => 12000,
            ])
            ->assertSessionHasErrors('montant');

        $cotisation = DB::table('cotisations')->where('id', $cotisationId)->first();
        $this->assertSame(0.0, (float) $cotisation->montant_paye);
        $this->assertSame('en_attente', $cotisation->statut);
    }

    public function test_un_paiement_partiel_est_refuse_sans_permission(): void
    {
        $auditeur = Users::create([
            'association_id' => $this->associationId,
            'name' => 'Auditeur Paiement',
            'email' => 'auditeur.paiement@example.test',
            'password' => bcrypt('secret'),
            'role' => 'auditeur',
        ]);
        $cotisationId = $this->createCotisation(10000);

        $this->actingAs($auditeur, 'web')
            ->post('/paiements', [
                'cotisation_id' => $cotisationId,
                'montant' => 4000,
            ])
            ->assertForbidden();

        $cotisation = DB::table('cotisations')->where('id', $cotisationId)->first();
        $this->assertSame(0.0, (float) $cotisation->montant_paye);
    }
}
