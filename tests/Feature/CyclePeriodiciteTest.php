<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CyclePeriodiciteTest extends TestCase
{
    use RefreshDatabase;

    private int $associationId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Périodicités',
            'statut' => 'en_activite',
        ]);
    }

    private function admin(): Users
    {
        return Users::create([
            'association_id' => $this->associationId,
            'name' => 'Admin Périodicités',
            'email' => 'admin-periodicites@example.test',
            'password' => bcrypt('secret'),
            'role' => 'administrateur',
        ]);
    }

    private function membre(): int
    {
        return DB::table('members')->insertGetId([
            'association_id' => $this->associationId,
            'nom' => 'Kone',
            'prenom' => 'Awa',
            'telephone' => '0700000088',
            'adresse' => 'Rue test',
            'date_adhesion' => '2026-01-01',
            'statut' => 'actif',
        ]);
    }

    private function periodicite(?int $associationId, string $code, ?int $dureeJours, ?int $dureeMois, bool $actif = true, bool $defaut = false): int
    {
        return DB::table('periodicites')->insertGetId([
            'association_id' => $associationId,
            'code_periodicite' => $code,
            'description' => ucfirst($code),
            'duree_jours' => $dureeJours,
            'duree_mois' => $dureeMois,
            'est_defaut' => $defaut,
            'actif' => $actif,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_la_page_de_creation_propose_les_periodicites_de_l_association(): void
    {
        $admin = $this->admin();

        // Périodicité standard de la plateforme.
        $this->periodicite(null, 'mensuelle', 30, 1);

        // Périodicité personnalisée de l'association (toutes les 2 semaines).
        $bimensuelle = $this->periodicite($this->associationId, 'bimensuelle', 15, 0, true, true);

        $this->actingAs($admin, 'web')
            ->get('/cycles/create')
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cycles/Create')
                ->has('periodicitesDisponibles', 2)
                ->where('periodicitesDisponibles.0.id', $bimensuelle)
                ->where('periodicitesDisponibles.0.code_periodicite', 'bimensuelle')
                ->where('periodicitesDisponibles.0.duree_jours', 15)
            );
    }

    public function test_un_cycle_utilise_la_duree_reelle_de_la_periodicite_choisie(): void
    {
        $admin = $this->admin();
        $membre = $this->membre();

        // Périodicité personnalisée : tours de 2 mois.
        $periode = $this->periodicite($this->associationId, 'bimestrielle', 60, 2, true, true);

        $this->actingAs($admin, 'web')
            ->post('/cycles', [
                'libelle' => 'Cycle BIMESTRIEL',
                'montant_cotisation' => 10000,
                'montant_caution' => 0,
                'periodicite' => 'bimestrielle',
                'periodicite_id' => $periode,
                'date_debut' => '2030-01-01',
                'delai_tolerance_jours' => 0,
                'membres' => [$membre],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $cycle = DB::table('cycles')->where('libelle', 'Cycle BIMESTRIEL')->first();

        $this->assertNotNull($cycle);
        $this->assertSame('bimestrielle', $cycle->periodicite);
        $this->assertSame($periode, (int) $cycle->periodicite_id);
        // Un seul membre => un seul tour de 2 mois.
        $this->assertSame('2030-03-01', $cycle->date_fin);
    }

    public function test_un_cycle_sans_statuts_autorises_accepte_tous_les_statuts_de_membres(): void
    {
        $admin = $this->admin();
        $actifId = DB::table('statuts_membres')->insertGetId([
            'association_id' => null,
            'code_statut' => 'actif',
            'description_statut' => 'Membre actif',
            'est_defaut' => true,
            'actif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $suspenduId = DB::table('statuts_membres')->insertGetId([
            'association_id' => null,
            'code_statut' => 'suspendu',
            'description_statut' => 'Membre suspendu',
            'est_defaut' => true,
            'actif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $membre = DB::table('members')->insertGetId([
            'association_id' => $this->associationId,
            'nom' => 'Susp',
            'prenom' => 'Awa',
            'telephone' => '0700000099',
            'adresse' => 'Rue test',
            'date_adhesion' => '2026-01-01',
            'statut' => 'suspendu',
        ]);

        $this->actingAs($admin, 'web')
            ->post('/cycles', [
                'libelle' => 'Cycle Tous Statuts',
                'montant_cotisation' => 10000,
                'montant_caution' => 0,
                'periodicite' => 'mensuelle',
                'date_debut' => '2030-01-01',
                'delai_tolerance_jours' => 0,
                'membres' => [$membre],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $cycle = DB::table('cycles')->where('libelle', 'Cycle Tous Statuts')->first();
        $this->assertNotNull($cycle);

        $statuts = json_decode($cycle->statuts_autorises, true);
        $this->assertIsArray($statuts);
        $this->assertEqualsCanonicalizing([$actifId, $suspenduId], $statuts);
        $this->assertDatabaseHas('cycle_member', [
            'cycle_id' => $cycle->id,
            'member_id' => $membre,
        ]);
    }

    public function test_une_periodicite_desactivee_par_l_association_n_est_plus_proposee(): void
    {
        $admin = $this->admin();

        // La plateforme propose « journalier », mais l'association l'a désactivé.
        $this->periodicite(null, 'journalier', 1, 0, true);
        $this->periodicite($this->associationId, 'journalier', 1, 0, false);
        $this->periodicite($this->associationId, 'mensuelle', 30, 1, true, true);

        $this->actingAs($admin, 'web')
            ->get('/cycles/create')
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cycles/Create')
                ->has('periodicitesDisponibles', 1)
                ->where('periodicitesDisponibles.0.code_periodicite', 'mensuelle')
            );
    }

    public function test_une_periodicite_non_autorisee_est_refusee_a_la_creation(): void
    {
        $admin = $this->admin();
        $membre = $this->membre();

        // Périodicité d'une autre association : ne doit jamais être acceptée.
        $autreAssociation = DB::table('associations')->insertGetId([
            'nom' => 'Autre association',
            'statut' => 'en_activite',
        ]);
        $periodeEtrangere = $this->periodicite($autreAssociation, 'mensuelle', 30, 1);

        $this->actingAs($admin, 'web')
            ->post('/cycles', [
                'libelle' => 'Cycle interdit',
                'montant_cotisation' => 10000,
                'periodicite' => 'mensuelle',
                'periodicite_id' => $periodeEtrangere,
                'date_debut' => '2030-01-01',
                'delai_tolerance_jours' => 0,
                'membres' => [$membre],
            ])
            ->assertSessionHasErrors('periodicite_id');

        $this->assertDatabaseMissing('cycles', ['libelle' => 'Cycle interdit']);
    }
}
