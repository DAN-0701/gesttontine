<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Association\Models\ParametrePenalite;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cotisation\Models\Penalites;
use Modules\Cotisation\Services\PenaliteService;
use Modules\Cycle\Models\Cycle;
use Modules\Cycle\Models\Tours;
use Modules\Members\Models\members;
use Tests\TestCase;

class PenalitesDynamiquesTest extends TestCase
{
    use RefreshDatabase;

    private int $associationA;
    private int $associationB;
    private int $adminA;
    private int $membreA;
    private int $membreB;
    private int $cycleA;
    private int $tourA;
    private int $cotisationA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->associationA = DB::table('associations')->insertGetId([
            'nom' => 'Association A',
            'statut' => 'en_activite',
        ]);

        $this->associationB = DB::table('associations')->insertGetId([
            'nom' => 'Association B',
            'statut' => 'en_activite',
        ]);

        $roleAdmin = DB::table('roles')->insertGetId([
            'association_id' => $this->associationA,
            'nom' => 'administrateur',
            'statut' => true,
            'est_defaut' => true,
        ]);

        $this->adminA = DB::table('users')->insertGetId([
            'association_id' => $this->associationA,
            'role_id' => $roleAdmin,
            'name' => 'Admin A',
            'email' => 'admin.a@example.test',
            'password' => bcrypt('secret'),
            'role' => 'gestionnaire',
        ]);

        $adminB = DB::table('users')->insertGetId([
            'association_id' => $this->associationB,
            'name' => 'Admin B',
            'email' => 'admin.b@example.test',
            'password' => bcrypt('secret'),
            'role' => 'gestionnaire',
        ]);

        $this->membreA = $this->creerMembre($this->associationA, 'Membre', 'A', '0100000001');
        $this->membreB = $this->creerMembre($this->associationB, 'Membre', 'B', '0100000002');

        $this->cycleA = DB::table('cycles')->insertGetId([
            'association_id' => $this->associationA,
            'libelle' => 'Cycle A',
            'montant_cotisation' => 10000,
            'periodicite' => 'mensuelle',
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-12-31',
            'delai_tolerance_jours' => 0,
            'montant_penalite' => 0,
            'frais_gestion' => 0,
            'statut' => 'actif',
            'createur_id' => $this->adminA,
        ]);

        $this->tourA = DB::table('tours')->insertGetId([
            'association_id' => $this->associationA,
            'cycle_id' => $this->cycleA,
            'numero' => 1,
            'date_prevue' => Carbon::today()->subDays(10)->toDateString(),
            'date_ouverture' => Carbon::today()->subDays(20)->toDateString(),
            'date_echeance' => Carbon::today()->subDays(10)->toDateString(),
            'statut' => 'ouvert',
            'montant_distribue' => 0,
        ]);

        $this->cotisationA = DB::table('cotisations')->insertGetId([
            'association_id' => $this->associationA,
            'tour_id' => $this->tourA,
            'membre_id' => $this->membreA,
            'montant_attendu' => 10000,
            'montant_paye' => 0,
            'statut' => 'en_attente',
        ]);

        // Données de l'association B pour vérifier l'isolation.
        $cycleB = DB::table('cycles')->insertGetId([
            'association_id' => $this->associationB,
            'libelle' => 'Cycle B',
            'montant_cotisation' => 5000,
            'periodicite' => 'mensuelle',
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-12-31',
            'delai_tolerance_jours' => 0,
            'montant_penalite' => 0,
            'frais_gestion' => 0,
            'statut' => 'actif',
            'createur_id' => $adminB,
        ]);

        $tourB = DB::table('tours')->insertGetId([
            'association_id' => $this->associationB,
            'cycle_id' => $cycleB,
            'numero' => 1,
            'date_prevue' => Carbon::today()->subDays(10)->toDateString(),
            'date_echeance' => Carbon::today()->subDays(10)->toDateString(),
            'statut' => 'ouvert',
            'montant_distribue' => 0,
        ]);

        DB::table('cotisations')->insert([
            'association_id' => $this->associationB,
            'tour_id' => $tourB,
            'membre_id' => $this->membreB,
            'montant_attendu' => 5000,
            'montant_paye' => 0,
            'statut' => 'en_attente',
        ]);
    }

    private function creerMembre(int $associationId, string $nom, string $prenom, string $telephone): int
    {
        return DB::table('members')->insertGetId([
            'association_id' => $associationId,
            'nom' => $nom,
            'prenom' => $prenom,
            'telephone' => $telephone,
            'adresse' => 'Abidjan',
            'date_adhesion' => Carbon::today()->toDateString(),
            'statut' => 'actif',
        ]);
    }

    private function parametreId(string $categorie, string $code, ?int $associationId = null): int
    {
        $query = DB::table('parametres_penalites')
            ->where('categorie', $categorie)
            ->where('code', $code);

        if ($associationId !== null) {
            $specificId = (clone $query)->where('association_id', $associationId)->value('id');
            if ($specificId !== null) {
                return (int) $specificId;
            }
        }

        return (int) (clone $query)->whereNull('association_id')->value('id');
    }

    private function creerRegle(
        int $associationId,
        string $condition,
        string $action,
        string $mode = 'MANUELLE',
        ?float $valeur = 5000,
        ?int $seuil = null
    ): int {
        return DB::table('regles_penalites')->insertGetId([
            'association_id' => $associationId,
            'nom' => "Règle {$condition} / {$action}",
            'description' => null,
            'action_parametre_id' => $this->parametreId('action', $action, $associationId),
            'condition_parametre_id' => $this->parametreId('condition', $condition, $associationId),
            'mode_parametre_id' => $this->parametreId('mode', $mode, $associationId),
            'seuil' => $seuil,
            'valeur' => $valeur,
            'actif' => true,
        ]);
    }

    public function test_le_catalogue_global_contient_les_seize_parametres(): void
    {
        $this->assertSame(7, ParametrePenalite::whereNull('association_id')->where('categorie', 'action')->count());
        $this->assertSame(6, ParametrePenalite::whereNull('association_id')->where('categorie', 'condition')->count());
        $this->assertSame(3, ParametrePenalite::whereNull('association_id')->where('categorie', 'mode')->count());
    }

    public function test_un_parametre_d_association_surcharge_le_parametre_global(): void
    {
        $globalId = $this->parametreId('action', 'AMENDE');

        $specificId = DB::table('parametres_penalites')->insertGetId([
            'association_id' => $this->associationA,
            'categorie' => 'action',
            'code' => 'AMENDE',
            'nom' => 'Amende personnalisée A',
            'autorise_automatique' => false,
            'autorise_manuelle' => true,
            'actif' => true,
        ]);

        $visiblesA = ParametrePenalite::visiblesPour($this->associationA)
            ->where('categorie', 'action')
            ->where('code', 'AMENDE')
            ->get();

        $this->assertCount(1, $visiblesA);
        $this->assertSame($specificId, $visiblesA->first()->id);
        $this->assertNotSame($globalId, $visiblesA->first()->id);
        $this->assertSame('Amende personnalisée A', $visiblesA->first()->nom);

        $visiblesB = ParametrePenalite::visiblesPour($this->associationB)
            ->where('categorie', 'action')
            ->where('code', 'AMENDE')
            ->first();

        $this->assertNotNull($visiblesB);
        $this->assertSame($globalId, $visiblesB->id);
        $this->assertNull($visiblesB->association_id);
    }

    public function test_application_manuelle_d_une_amende_fixe(): void
    {
        $regleId = $this->creerRegle($this->associationA, 'ABSENCE_REUNION', 'AMENDE', 'MANUELLE', 5000);

        $penalite = (new PenaliteService())->appliquerManuellement([
            'membre_id' => $this->membreA,
            'regle_penalite_id' => $regleId,
            'commentaire_application' => 'Absence constatée',
        ], null, $this->associationA);

        $this->assertSame(5000.0, (float) $penalite->montant);
        $this->assertSame('due', $penalite->statut);
        $this->assertNull($penalite->date_fin);
        $this->assertSame($this->associationA, (int) $penalite->association_id);
        $this->assertSame($this->membreA, (int) $penalite->membre_id);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'penalite_manuelle',
            'model_type' => 'Penalites',
            'model_id' => $penalite->id,
        ]);
    }

    public function test_application_manuelle_d_une_amende_en_pourcentage(): void
    {
        $regleId = $this->creerRegle($this->associationA, 'RETARD_VERSEMENT', 'AMENDE_POURCENTAGE', 'MANUELLE', 10);

        $cotisation = Cotisation::withoutGlobalScopes()->findOrFail($this->cotisationA);

        $penalite = (new PenaliteService())->appliquerManuellement([
            'membre_id' => $this->membreA,
            'regle_penalite_id' => $regleId,
            'cotisation_id' => $cotisation->id,
        ], null, $this->associationA);

        $this->assertSame(1000.0, (float) $penalite->montant);
        $this->assertSame($cotisation->id, (int) $penalite->cotisation_id);
    }

    public function test_une_sanction_non_financiere_n_a_pas_de_montant_et_calcule_sa_date_de_fin(): void
    {
        $regleId = $this->creerRegle($this->associationA, 'NON_RESPECT_REGLEMENT', 'SUSPENSION_VOTE', 'MANUELLE', 5);

        $penalite = (new PenaliteService())->appliquerManuellement([
            'membre_id' => $this->membreA,
            'regle_penalite_id' => $regleId,
            'date_application' => '2026-03-10',
        ], null, $this->associationA);

        $this->assertNull($penalite->montant);
        $this->assertSame('appliquee', $penalite->statut);
        $this->assertSame('2026-03-15', Carbon::parse($penalite->date_fin)->toDateString());
    }

    public function test_une_sanction_sans_duree_est_appliquee_sans_date_de_fin(): void
    {
        $regleId = $this->creerRegle($this->associationA, 'ABSENCE_ASSEMBLEE', 'AVERTISSEMENT', 'MANUELLE', 0);

        $penalite = (new PenaliteService())->appliquerManuellement([
            'membre_id' => $this->membreA,
            'regle_penalite_id' => $regleId,
        ], null, $this->associationA);

        $this->assertNull($penalite->montant);
        $this->assertSame('appliquee', $penalite->statut);
        $this->assertNull($penalite->date_fin);
    }

    public function test_l_application_automatique_du_retard_est_idempotente(): void
    {
        $this->creerRegle($this->associationA, 'RETARD_COTISATION', 'AMENDE', 'AUTOMATIQUE', 2500, 0);

        $cotisation = Cotisation::withoutGlobalScopes()->findOrFail($this->cotisationA);
        $tour = Tours::withoutGlobalScopes()->findOrFail($this->tourA);
        $cycle = Cycle::withoutGlobalScopes()->findOrFail($this->cycleA);

        $service = new PenaliteService();
        $premiere = $service->appliquerRetard($cotisation, $cycle, $tour);
        $seconde = $service->appliquerRetard($cotisation, $cycle, $tour);

        $this->assertNotNull($premiere);
        $this->assertSame(2500.0, (float) $premiere->montant);
        $this->assertSame('due', $premiere->statut);
        $this->assertSame('retard_cotisation:' . $cotisation->id, $premiere->cle_idempotence);
        $this->assertNull($seconde);
        $this->assertSame(1, Penalites::withoutGlobalScopes()->where('cotisation_id', $cotisation->id)->count());
    }

    public function test_l_application_automatique_ignore_les_conditions_autres_que_le_retard(): void
    {
        $this->creerRegle($this->associationA, 'ABSENCE_REUNION', 'AMENDE', 'AUTOMATIQUE', 2500, 0);

        $cotisation = Cotisation::withoutGlobalScopes()->findOrFail($this->cotisationA);
        $tour = Tours::withoutGlobalScopes()->findOrFail($this->tourA);
        $cycle = Cycle::withoutGlobalScopes()->findOrFail($this->cycleA);

        $penalite = (new PenaliteService())->appliquerRetard($cotisation, $cycle, $tour);

        $this->assertNull($penalite);
        $this->assertSame(0, Penalites::withoutGlobalScopes()->count());
    }

    public function test_l_application_automatique_respecte_le_seuil_de_retard(): void
    {
        $this->creerRegle($this->associationA, 'RETARD_COTISATION', 'AMENDE', 'AUTOMATIQUE', 2500, 30);

        $cotisation = Cotisation::withoutGlobalScopes()->findOrFail($this->cotisationA);
        $tour = Tours::withoutGlobalScopes()->findOrFail($this->tourA);
        $cycle = Cycle::withoutGlobalScopes()->findOrFail($this->cycleA);

        // Le tour est en retard de 10 jours, la règle exige 30 jours.
        $penalite = (new PenaliteService())->appliquerRetard($cotisation, $cycle, $tour);

        $this->assertNull($penalite);
    }

    public function test_une_regle_ne_peut_pas_etre_appliquee_sur_une_autre_association(): void
    {
        $regleB = $this->creerRegle($this->associationB, 'ABSENCE_REUNION', 'AMENDE', 'MANUELLE', 5000);

        $this->expectException(ValidationException::class);

        (new PenaliteService())->appliquerManuellement([
            'membre_id' => $this->membreA,
            'regle_penalite_id' => $regleB,
        ], null, $this->associationA);
    }

    public function test_un_membre_ne_peut_pas_recevoir_la_penalite_d_une_autre_association(): void
    {
        $regleA = $this->creerRegle($this->associationA, 'ABSENCE_REUNION', 'AMENDE', 'MANUELLE', 5000);

        $this->expectException(ValidationException::class);

        (new PenaliteService())->appliquerManuellement([
            'membre_id' => $this->membreB,
            'regle_penalite_id' => $regleA,
        ], null, $this->associationA);
    }

    public function test_la_page_des_penalites_est_protegee_par_la_permission_consulter(): void
    {
        $permissionId = (int) DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'penalite.consulter')
            ->value('id');

        $gestionnaire = DB::table('users')->insertGetId([
            'association_id' => $this->associationA,
            'name' => 'Gestionnaire A',
            'email' => 'gestionnaire.a@example.test',
            'password' => bcrypt('secret'),
            'role' => 'responsable_operations',
        ]);

        DB::table('user_permissions')->insert([
            'association_id' => $this->associationA,
            'user_id' => $gestionnaire,
            'permission_id' => $permissionId,
            'autorise' => false,
        ]);

        $this->actingAs(\App\Models\Users::findOrFail($gestionnaire), 'web')
            ->get('/penalites')
            ->assertForbidden();

        DB::table('user_permissions')
            ->where('user_id', $gestionnaire)
            ->where('permission_id', $permissionId)
            ->update(['autorise' => true]);

        $this->actingAs(\App\Models\Users::findOrFail($gestionnaire), 'web')
            ->get('/penalites')
            ->assertOk();
    }

    public function test_l_administrateur_d_association_accede_aux_penalites_et_aux_parametres(): void
    {
        $admin = \App\Models\Users::findOrFail($this->adminA);

        $this->actingAs($admin, 'web')->get('/penalites')->assertOk();
        $this->actingAs($admin, 'web')->get('/administration/penalites-regles')->assertOk();
        $this->actingAs($admin, 'web')->get('/administration/parametres-penalites')->assertOk();
    }

    public function test_un_utilisateur_sans_permission_ne_peut_pas_appliquer_une_penalite(): void
    {
        $permissionId = (int) DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'penalite.appliquer')
            ->value('id');

        $gestionnaire = DB::table('users')->insertGetId([
            'association_id' => $this->associationA,
            'name' => 'Gestionnaire B',
            'email' => 'gestionnaire.b@example.test',
            'password' => bcrypt('secret'),
            'role' => 'responsable_operations',
        ]);

        DB::table('user_permissions')->insert([
            'association_id' => $this->associationA,
            'user_id' => $gestionnaire,
            'permission_id' => $permissionId,
            'autorise' => false,
        ]);

        $regleId = $this->creerRegle($this->associationA, 'ABSENCE_REUNION', 'AMENDE', 'MANUELLE', 5000);

        $this->actingAs(\App\Models\Users::findOrFail($gestionnaire), 'web')
            ->post('/penalites/appliquer', [
                'membre_id' => $this->membreA,
                'regle_penalite_id' => $regleId,
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('penalites', 0);
    }

    public function test_un_parametre_global_ne_peut_pas_etre_modifie_par_une_association(): void
    {
        $global = ParametrePenalite::whereNull('association_id')->where('code', 'AMENDE')->firstOrFail();

        $this->actingAs(\App\Models\Users::findOrFail($this->adminA), 'web')
            ->post("/administration/parametres-penalites/{$global->id}", [
                'categorie' => 'action',
                'code' => 'AMENDE',
                'nom' => 'Tentative de modification',
            ])
            ->assertForbidden();
    }
}
