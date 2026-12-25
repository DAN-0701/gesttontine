<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Cycle\Models\Cycle;
use Tests\TestCase;

class DashboardStatistiquesCotisationTest extends TestCase
{
    use RefreshDatabase;

    private int $associationId;

    private int $autreAssociationId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Statistiques',
            'statut' => 'en_activite',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->autreAssociationId = DB::table('associations')->insertGetId([
            'nom' => 'Autre Association Statistiques',
            'statut' => 'en_activite',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function adminAssociation(): Users
    {
        return Users::create([
            'association_id' => $this->associationId,
            'name' => 'Admin Statistiques',
            'email' => 'admin-statistiques@example.test',
            'password' => bcrypt('secret'),
            'role' => 'administrateur',
        ]);
    }

    /**
     * @return array{admin:Users,cycleId:int,autreCycleId:int,tourUn:int,tourDeux:int}
     */
    private function donneesDeTest(): array
    {
        $admin = $this->adminAssociation();

        $cycleId = $this->creerCycle($this->associationId, 'Cycle statistiques', (int) $admin->id);
        $autreCycleId = $this->creerCycle($this->autreAssociationId, 'Cycle autre association', (int) $admin->id);

        $tourUn = $this->creerTour($this->associationId, $cycleId, 1, '2026-02-01');
        $tourDeux = $this->creerTour($this->associationId, $cycleId, 2, '2026-03-01');
        $autreTour = $this->creerTour($this->autreAssociationId, $autreCycleId, 1, '2026-02-01');

        $membre = $this->creerMembre($this->associationId, 'Membre Stats', '0700000001');
        $autreMembre = $this->creerMembre($this->autreAssociationId, 'Membre Autre', '0700000002');

        $cotisationUn = $this->creerCotisation($this->associationId, $tourUn, $membre, 10000, 6000, 'partielle');
        $cotisationDeux = $this->creerCotisation($this->associationId, $tourUn, $membre, 10000, 4000, 'partielle');
        $this->creerCotisation($this->associationId, $tourDeux, $membre, 10000, 10000, 'couverte_par_caution');
        $autreCotisation = $this->creerCotisation($this->autreAssociationId, $autreTour, $autreMembre, 10000, 7000, 'partielle');

        $this->creerPaiement($this->associationId, $cotisationUn, 6000, 'Espèces', '2026-02-01', (int) $admin->id);
        $this->creerPaiement($this->associationId, $cotisationDeux, 4000, 'Orange Money', '2026-02-01', (int) $admin->id);
        $this->creerPaiement($this->associationId, $cotisationUn, 5000, 'Espèces', '2026-02-02', (int) $admin->id, true);
        $this->creerPaiement($this->autreAssociationId, $autreCotisation, 7000, 'Banque', '2026-02-01', (int) $admin->id);

        // La caution a soldé la cotisation du tour 2 sans créer de ligne de paiement.

        return [
            'admin' => $admin,
            'cycleId' => $cycleId,
            'autreCycleId' => $autreCycleId,
            'tourUn' => $tourUn,
            'tourDeux' => $tourDeux,
        ];
    }

    public function test_les_graphiques_du_cycle_excluent_annulation_caution_et_autre_association(): void
    {
        $donnees = $this->donneesDeTest();

        $this->actingAs($donnees['admin'], 'web')
            ->get('/dashboard?cycle_id='.$donnees['cycleId'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->has('statistiquesCotisations', 2)
                ->where('statistiquesCotisations.0.numero', 1)
                ->where('statistiquesCotisations.0.attendu', 20000)
                ->where('statistiquesCotisations.0.collecte', 10000)
                ->where('statistiquesCotisations.1.numero', 2)
                ->where('statistiquesCotisations.1.attendu', 10000)
                ->where('statistiquesCotisations.1.collecte', 0)
                ->has('statistiquesModesPaiement', 2)
                ->where('statistiquesModesPaiement.0.mode', 'Espèces')
                ->where('statistiquesModesPaiement.0.total', 6000)
                ->where('statistiquesModesPaiement.1.mode', 'Orange Money')
                ->where('statistiquesModesPaiement.1.total', 4000));
    }

    public function test_le_filtre_tour_ne_affiche_que_le_tour_choisi(): void
    {
        $donnees = $this->donneesDeTest();

        $this->actingAs($donnees['admin'], 'web')
            ->get('/dashboard?cycle_id='.$donnees['cycleId'].'&tour_id='.$donnees['tourDeux'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('statistiquesCotisations', 1)
                ->where('filtresStatistiques.tour_id', $donnees['tourDeux'])
                ->where('statistiquesCotisations.0.numero', 2)
                ->where('statistiquesCotisations.0.attendu', 10000)
                ->where('statistiquesCotisations.0.collecte', 0)
                ->has('statistiquesModesPaiement', 0));
    }

    public function test_le_filtre_de_periode_filtre_echeances_et_paiements(): void
    {
        $donnees = $this->donneesDeTest();

        $this->actingAs($donnees['admin'], 'web')
            ->get('/dashboard?cycle_id='.$donnees['cycleId']
                .'&periode_stat=personnalise&date_debut_stat=2026-02-01&date_fin_stat=2026-02-28')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filtresStatistiques.periode', 'personnalise')
                ->has('statistiquesCotisations', 1)
                ->where('statistiquesCotisations.0.numero', 1)
                ->where('statistiquesCotisations.0.collecte', 10000)
                ->has('statistiquesModesPaiement', 2));
    }

    public function test_un_super_admin_en_administration_association_voit_uniquement_lassociation_selectionnee(): void
    {
        $donnees = $this->donneesDeTest();
        $superAdmin = Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Admin Assistance',
            'email' => 'super-admin-assistance@example.test',
            'password' => bcrypt('secret'),
            'role' => 'super_admin',
        ]);

        $this->actingAs($superAdmin, 'web')
            ->withSession(['active_association_id' => $this->associationId])
            ->get('/dashboard?cycle_id='.$donnees['autreCycleId'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedCycleId', $donnees['cycleId'])
                ->has('statistiquesCotisations', 2)
                ->where('statistiquesCotisations.0.attendu', 20000)
                ->where('statistiquesCotisations.0.collecte', 10000)
                ->where('statistiquesModesPaiement.0.mode', 'Espèces')
                ->where('statistiquesModesPaiement.0.total', 6000));
    }

    private function creerCycle(int $associationId, string $libelle, int $createurId): int
    {
        return Cycle::create([
            'association_id' => $associationId,
            'libelle' => $libelle,
            'montant_cotisation' => 10000,
            'periodicite' => 'mensuelle',
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-12-31',
            'statut' => 'actif',
            'createur_id' => $createurId,
        ])->id;
    }

    private function creerTour(int $associationId, int $cycleId, int $numero, string $datePrevue): int
    {
        return DB::table('tours')->insertGetId([
            'association_id' => $associationId,
            'cycle_id' => $cycleId,
            'numero' => $numero,
            'date_prevue' => $datePrevue,
            'date_echeance' => $datePrevue,
            'statut' => 'ouvert',
        ]);
    }

    private function creerMembre(int $associationId, string $nom, string $telephone): int
    {
        return DB::table('members')->insertGetId([
            'association_id' => $associationId,
            'nom' => $nom,
            'prenom' => 'Test',
            'telephone' => $telephone,
            'adresse' => 'Adresse test',
            'date_adhesion' => '2026-01-01',
            'statut' => 'actif',
        ]);
    }

    private function creerCotisation(
        int $associationId,
        int $tourId,
        int $membreId,
        int $attendu,
        int $paye,
        string $statut
    ): int {
        return DB::table('cotisations')->insertGetId([
            'association_id' => $associationId,
            'tour_id' => $tourId,
            'membre_id' => $membreId,
            'montant_attendu' => $attendu,
            'montant_paye' => $paye,
            'statut' => $statut,
        ]);
    }

    private function creerPaiement(
        int $associationId,
        int $cotisationId,
        int $montant,
        string $mode,
        string $date,
        int $enregistrePar,
        bool $annule = false
    ): int {
        return DB::table('paiements')->insertGetId([
            'association_id' => $associationId,
            'cotisation_id' => $cotisationId,
            'montant' => $montant,
            'date_paiement' => $date,
            'mode' => $mode,
            'type_paiement' => 'normal',
            'enregistre_par' => $enregistrePar,
            'annule' => $annule,
        ]);
    }
}
