<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RecuPaiementLisibleTest extends TestCase
{
    use RefreshDatabase;

    private int $associationId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Reçu Lisible',
            'statut' => 'en_activite',
        ]);
    }

    public function test_le_recu_identifie_clairement_le_membre_le_cycle_le_tour_et_le_type_de_paiement(): void
    {
        $admin = Users::create([
            'association_id' => $this->associationId,
            'name' => 'Admin Reçu',
            'email' => 'admin.recu@example.test',
            'password' => bcrypt('secret'),
            'role' => 'administrateur',
        ]);

        $cycleId = DB::table('cycles')->insertGetId([
            'association_id' => $this->associationId,
            'libelle' => 'Cycle reçu lisible',
            'montant_cotisation' => 10000,
            'periodicite' => 'mensuelle',
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-12-31',
            'statut' => 'actif',
            'createur_id' => $admin->id,
        ]);
        $memberId = DB::table('members')->insertGetId([
            'association_id' => $this->associationId,
            'nom' => 'Payeur',
            'prenom' => 'Paul',
            'telephone' => '0700000009',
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
        $cotisationId = DB::table('cotisations')->insertGetId([
            'association_id' => $this->associationId,
            'tour_id' => $tourId,
            'membre_id' => $memberId,
            'montant_attendu' => 10000,
            'montant_paye' => 10000,
            'statut' => 'couverte_par_caution',
        ]);
        $paiementId = DB::table('paiements')->insertGetId([
            'association_id' => $this->associationId,
            'cotisation_id' => $cotisationId,
            'montant' => 4000,
            'date_paiement' => '2026-02-01',
            'mode' => 'Espèces',
            'reference' => 'REF-REC-123',
            'type_paiement' => 'anticipe_partiel',
        ]);

        $this->actingAs($admin, 'web')
            ->get("/paiements/{$paiementId}/recu")
            ->assertOk()
            ->assertSee('Ce reçu concerne')
            ->assertSee('Paul Payeur')
            ->assertSee('Cycle reçu lisible')
            ->assertSee('Tour n° 1')
            ->assertSee('Paiement anticipé (partiel)')
            ->assertSee('Couverte par caution')
            ->assertSee('Montant de ce paiement')
            ->assertSee('4 000 FCFA')
            ->assertSee('Total payé :</span> <strong>10 000 FCFA</strong>', false)
            ->assertDontSee('Historique des paiements de cette cotisation');
    }

    public function test_un_recu_dune_autre_association_est_refuse(): void
    {
        $autreAssociationId = DB::table('associations')->insertGetId([
            'nom' => 'Autre Association Reçu',
            'statut' => 'en_activite',
        ]);
        $admin = Users::create([
            'association_id' => $autreAssociationId,
            'name' => 'Admin Autre',
            'email' => 'admin.autre.recu@example.test',
            'password' => bcrypt('secret'),
            'role' => 'administrateur',
        ]);

        $cycleId = DB::table('cycles')->insertGetId([
            'association_id' => $this->associationId,
            'libelle' => 'Cycle tiers',
            'montant_cotisation' => 10000,
            'periodicite' => 'mensuelle',
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-12-31',
            'statut' => 'actif',
            'createur_id' => $admin->id,
        ]);
        $memberId = DB::table('members')->insertGetId([
            'association_id' => $this->associationId,
            'nom' => 'Tiers',
            'prenom' => 'Member',
            'telephone' => '0700000010',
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
        $cotisationId = DB::table('cotisations')->insertGetId([
            'association_id' => $this->associationId,
            'tour_id' => $tourId,
            'membre_id' => $memberId,
            'montant_attendu' => 10000,
            'montant_paye' => 4000,
            'statut' => 'partielle',
        ]);
        $paiementId = DB::table('paiements')->insertGetId([
            'association_id' => $this->associationId,
            'cotisation_id' => $cotisationId,
            'montant' => 4000,
            'date_paiement' => '2026-02-01',
            'mode' => 'Espèces',
            'type_paiement' => 'normal',
        ]);

        $this->actingAs($admin, 'web')
            ->get("/paiements/{$paiementId}/recu")
            ->assertForbidden();
    }
}
