<?php

namespace Tests\Feature;

use App\Models\Users;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Abonnement\Models\Abonnement;
use Modules\Abonnement\Models\AssociationAbonnement;
use Modules\Abonnement\Models\SouscriptionAbonnement;
use Modules\Cycle\Models\cycle as Cycle;
use Tests\TestCase;

class SuperAdminDashboardStatsTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): Users
    {
        return Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Admin Dashboard',
            'email' => 'super-admin-dashboard@example.test',
            'password' => bcrypt('secret'),
            'role' => 'super_admin',
        ]);
    }

    public function test_le_dashboard_affiche_les_souscriptions_les_revenus_et_la_repartition_des_abonnements(): void
    {
        $superAdmin = $this->superAdmin();
        $associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Dashboard',
            'statut' => 'en_activite',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $packPopulaire = Abonnement::create([
            'nom' => 'Pack Populaire',
            'description' => 'Formule la plus choisie.',
            'montant' => 25000,
            'duree_mois' => 3,
            'frais_gestion_cycle' => 500,
            'statut' => 'actif',
        ]);
        $packSecondaire = Abonnement::create([
            'nom' => 'Pack Secondaire',
            'description' => 'Autre formule.',
            'montant' => 10000,
            'duree_mois' => 1,
            'frais_gestion_cycle' => 250,
            'statut' => 'actif',
        ]);

        SouscriptionAbonnement::create([
            'abonnement_id' => $packPopulaire->id,
            'association_id' => $associationId,
            'email' => 'paye@example.test',
            'montant_paye' => 25000,
            'statut' => 'paye',
            'date_souscription' => now(),
        ]);
        SouscriptionAbonnement::create([
            'abonnement_id' => $packSecondaire->id,
            'association_id' => $associationId,
            'email' => 'en-attente@example.test',
            'montant_paye' => 99999,
            'statut' => 'en_attente',
            'date_souscription' => now(),
        ]);

        foreach ([['actif', 500], ['termine', 1000], ['inactif', 7000]] as [$statut, $frais]) {
            Cycle::create([
                'association_id' => $associationId,
                'libelle' => 'Cycle '.$statut,
                'montant_cotisation' => 1000,
                'periodicite' => 'mensuelle',
                'date_debut' => '2026-01-01',
                'date_fin' => '2026-12-31',
                'frais_gestion' => $frais,
                'statut' => $statut,
                'createur_id' => $superAdmin->id,
            ]);
        }

        foreach (['souscription', 'renouvellement'] as $typeChangement) {
            AssociationAbonnement::create([
                'association_id' => $associationId,
                'abonnement_id' => $packPopulaire->id,
                'date_debut' => $typeChangement === 'renouvellement'
                    ? now()->toDateString()
                    : now()->subMonth()->startOfMonth()->toDateString(),
                'date_fin' => now()->addMonths(2)->endOfMonth()->toDateString(),
                'statut' => 'actif',
                'type_changement' => $typeChangement,
            ]);
        }
        AssociationAbonnement::create([
            'association_id' => $associationId,
            'abonnement_id' => $packSecondaire->id,
            'date_debut' => now()->toDateString(),
            'date_fin' => now()->addMonth()->endOfMonth()->toDateString(),
            'statut' => 'actif',
            'type_changement' => 'souscription',
        ]);

        $this->actingAs($superAdmin, 'web')
            ->get('/super-admin/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SuperAdmin/Dashboard')
                ->where('stats.total_souscriptions', 1)
                ->where('stats.montant_souscriptions', 25000)
                ->where('stats.montant_frais_cotisation', 1500)
                ->where('stats.montant_total', 26500)
                ->has('statistiques.evolution_revenus', Carbon::now()->daysInMonth)
                ->has('statistiques.inscriptions_associations', Carbon::now()->daysInMonth)
                ->where('statistiques.revenus_par_formule.0.nom', 'Pack Populaire')
                ->where('statistiques.revenus_par_formule.0.achats', 1)
                ->where('statistiques.revenus_par_formule.0.revenus', 25000)
                ->where('statistiques.evolution_revenus.'.(Carbon::now()->day - 1).'.total', 25000)
                ->where('statistiques.inscriptions_associations.'.(Carbon::now()->day - 1).'.total', 1)
                ->where('statistiques.renouvellements.renouvellements', 1)
                ->where('statistiques.renouvellements.non_renouvellements', 0));
    }

    public function test_les_changements_de_formule_comptent_comme_renouvellement(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 18, 12));

        try {
            $superAdmin = $this->superAdmin();
            $formule = Abonnement::create([
                'nom' => 'Pack Changement',
                'description' => 'Formule utilisée pour les changements.',
                'montant' => 20000,
                'duree_mois' => 1,
                'frais_gestion_cycle' => 100,
                'statut' => 'actif',
            ]);

            foreach (['montee', 'descente'] as $typeChangement) {
                $associationId = DB::table('associations')->insertGetId([
                    'nom' => 'Association '.$typeChangement,
                    'statut' => 'en_activite',
                ]);
                AssociationAbonnement::create([
                    'association_id' => $associationId,
                    'abonnement_id' => $formule->id,
                    'date_debut' => '2026-12-10',
                    'date_fin' => '2027-01-09',
                    'statut' => 'actif',
                    'type_changement' => $typeChangement,
                ]);
            }

            $this->actingAs($superAdmin, 'web')
                ->get('/super-admin/dashboard?periode=mois&reference=2026-12')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('statistiques.renouvellements.renouvellements', 2)
                    ->where('statistiques.renouvellements.montees', 1)
                    ->where('statistiques.renouvellements.non_renouvellements', 0));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_les_filtres_de_periode_agissent_sur_les_quatre_graphiques_sans_compter_les_echecs(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 18, 12));

        try {
            $superAdmin = $this->superAdmin();
            $associationId = DB::table('associations')->insertGetId([
                'nom' => 'Association Filtres',
                'statut' => 'en_activite',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $formule = Abonnement::create([
                'nom' => 'Pack Filtres',
                'description' => 'Formule utilisée pour les tests de période.',
                'montant' => 10000,
                'duree_mois' => 1,
                'frais_gestion_cycle' => 100,
                'statut' => 'actif',
            ]);

            foreach ([
                ['paye', now(), 15000],
                ['paye', now()->subMonth(), 7000],
                ['en_attente', now(), 999999],
                ['annule', now(), 888888],
            ] as [$statut, $date, $montant]) {
                SouscriptionAbonnement::create([
                    'abonnement_id' => $formule->id,
                    'association_id' => $associationId,
                    'email' => $statut.'-filtre@example.test',
                    'montant_paye' => $montant,
                    'statut' => $statut,
                    'date_souscription' => $date,
                ]);
            }

            $this->actingAs($superAdmin, 'web')
                ->get('/super-admin/dashboard?periode=mois&reference=2026-12')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('SuperAdmin/Dashboard')
                    ->where('filtresStatistiques.periode', 'mois')
                    ->where('filtresStatistiques.granularite', 'jour')
                    ->where('statistiques.revenus_par_formule.0.achats', 1)
                    ->where('statistiques.revenus_par_formule.0.revenus', 15000)
                    ->where('statistiques.evolution_revenus.17.total', 15000)
                    ->where('statistiques.inscriptions_associations.17.total', 1));

            $this->actingAs($superAdmin, 'web')
                ->get('/super-admin/dashboard?periode=annee&annee=2026')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('filtresStatistiques.periode', 'annee')
                    ->where('filtresStatistiques.granularite', 'mois')
                    ->has('statistiques.evolution_revenus', 12)
                    ->where('statistiques.revenus_par_formule.0.achats', 2)
                    ->where('statistiques.revenus_par_formule.0.revenus', 22000)
                    ->where('statistiques.evolution_revenus.10.total', 7000)
                    ->where('statistiques.evolution_revenus.11.total', 15000)
                    ->where('statistiques.inscriptions_associations.11.total', 1));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_laccueil_super_admin_reste_reserve_aux_comptes_sans_association(): void
    {
        $associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Admin',
            'statut' => 'en_activite',
        ]);
        $admin = Users::create([
            'association_id' => $associationId,
            'name' => 'Admin Association',
            'email' => 'admin-dashboard@example.test',
            'password' => bcrypt('secret'),
            'role' => 'administrateur',
        ]);

        $this->actingAs($admin, 'web')
            ->get('/super-admin/dashboard')
            ->assertForbidden();
    }
}
