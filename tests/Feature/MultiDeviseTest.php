<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MultiDeviseTest extends TestCase
{
    use RefreshDatabase;

    private int $associationId;

    private int $xofId;

    private int $eurId;

    private string $eurSymbole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Multi Devises',
            'statut' => 'en_activite',
        ]);

        $xof = DB::table('devises')->whereNull('association_id')->where('code_devise', 'XOF')->first();
        $eur = DB::table('devises')->whereNull('association_id')->where('code_devise', 'EUR')->first();

        $this->assertNotNull($xof, 'La devise XOF doit être seedée par les migrations.');
        $this->assertNotNull($eur, 'La devise EUR doit être seedée par les migrations.');

        $this->xofId = (int) $xof->id;
        $this->eurId = (int) $eur->id;
        $this->eurSymbole = $eur->symbole ?: $eur->code_devise;
    }

    private function admin(): Users
    {
        return Users::create([
            'association_id' => $this->associationId,
            'name' => 'Administrateur Multi Devises',
            'email' => 'admin-multi-devises@example.test',
            'password' => bcrypt('secret'),
            'role' => 'administrateur',
        ]);
    }

    private function createMember(): int
    {
        return DB::table('members')->insertGetId([
            'association_id' => $this->associationId,
            'nom' => 'Dupont',
            'prenom' => 'Alice',
            'telephone' => '0700000099',
            'adresse' => 'Rue de test',
            'date_adhesion' => '2026-01-01',
            'statut' => 'actif',
        ]);
    }

    private function createCycleWithDevise(string $code, string $symbole, int $deviseId, string $libelle): int
    {
        return DB::table('cycles')->insertGetId([
            'association_id' => $this->associationId,
            'libelle' => $libelle,
            'montant_cotisation' => 10000,
            'montant_caution' => 5000,
            'periodicite' => 'mensuelle',
            'devise_id' => $deviseId,
            'devise_code' => $code,
            'devise_symbole' => $symbole,
            'date_debut' => '2030-01-01',
            'date_fin' => '2030-12-31',
            'statut' => 'brouillon',
            'createur_id' => DB::table('users')->value('id'),
        ]);
    }

    public function test_un_cycle_peut_etre_cree_dans_une_devise_differente_sans_changer_le_defaut(): void
    {
        $admin = $this->admin();

        $base = [
            'montant_cotisation' => 10000,
            'montant_caution' => 5000,
            'periodicite' => 'mensuelle',
            'date_debut' => '2030-01-01',
        ];

        $this->actingAs($admin, 'web')
            ->post('/cycles', $base + ['libelle' => 'Cycle XOF', 'devise_id' => $this->xofId])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($admin, 'web')
            ->post('/cycles', $base + ['libelle' => 'Cycle EUR', 'devise_id' => $this->eurId])
            ->assertRedirect()
            ->assertSessionHas('success');

        $cycleXof = DB::table('cycles')->where('libelle', 'Cycle XOF')->first();
        $cycleEur = DB::table('cycles')->where('libelle', 'Cycle EUR')->first();

        $this->assertNotNull($cycleXof);
        $this->assertNotNull($cycleEur);

        // Chaque cycle fige sa propre devise.
        $this->assertSame('XOF', $cycleXof->devise_code);
        $this->assertSame($this->eurSymbole, $cycleEur->devise_symbole);
        $this->assertSame('EUR', $cycleEur->devise_code);
        $this->assertSame($this->eurId, (int) $cycleEur->devise_id);
        $this->assertSame($this->xofId, (int) $cycleXof->devise_id);

        // La devise par défaut de l'association n'a pas bougé : toujours XOF.
        $this->assertSame(0, DB::table('association_devises')->where('association_id', $this->associationId)->count());
        $this->assertSame(
            'XOF',
            DB::table('devises')->whereNull('association_id')->where('est_defaut', true)->value('code_devise')
        );
    }

    public function test_une_devise_inactive_pour_l_association_est_refusee(): void
    {
        $admin = $this->admin();

        DB::table('association_devises')->insert([
            'association_id' => $this->associationId,
            'devise_id' => $this->eurId,
            'est_actif' => false,
            'est_defaut' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin, 'web')
            ->post('/cycles', [
                'libelle' => 'Cycle devise inactive',
                'montant_cotisation' => 10000,
                'montant_caution' => 0,
                'periodicite' => 'mensuelle',
                'date_debut' => '2030-01-01',
                'devise_id' => $this->eurId,
            ])
            ->assertSessionHasErrors('devise_id');

        $this->assertSame(0, DB::table('cycles')->where('libelle', 'Cycle devise inactive')->count());
    }

    public function test_le_paiement_et_la_caution_utilisent_la_devise_du_cycle(): void
    {
        $admin = $this->admin();
        $memberId = $this->createMember();

        $cycleId = $this->createCycleWithDevise('EUR', $this->eurSymbole, $this->eurId, 'Cycle EUR opérationnel');

        DB::table('cycle_member')->insert([
            'cycle_id' => $cycleId,
            'member_id' => $memberId,
            'rang' => 1,
        ]);

        $tourId = DB::table('tours')->insertGetId([
            'cycle_id' => $cycleId,
            'numero' => 1,
            'date_prevue' => '2030-02-01',
            'statut' => 'ouvert',
        ]);

        $cotisationId = DB::table('cotisations')->insertGetId([
            'association_id' => $this->associationId,
            'tour_id' => $tourId,
            'membre_id' => $memberId,
            'montant_attendu' => 10000,
            'montant_paye' => 0,
            'statut' => 'en_attente',
        ]);

        // Paiement manuel : la notification doit afficher le symbole de la devise du cycle.
        $this->actingAs($admin, 'web')
            ->post('/paiements', [
                'cotisation_id' => $cotisationId,
                'montant' => 4000,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $paiementMessage = DB::table('notifications')
            ->where('type', 'paiement_manuel')
            ->value('message');

        $this->assertNotNull($paiementMessage);
        $this->assertStringContainsString($this->eurSymbole, $paiementMessage);

        // Caution : le message de confirmation utilise aussi la devise du cycle.
        $this->actingAs($admin, 'web')
            ->post("/cycles/{$cycleId}/caution", [
                'member_id' => $memberId,
                'montant' => 2500,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $caution = DB::table('cautions')
            ->where('cycle_id', $cycleId)
            ->where('member_id', $memberId)
            ->first();

        $this->assertNotNull($caution);
        $this->assertSame(2500.0, (float) $caution->montant_initial);
        $this->assertStringContainsString($this->eurSymbole, session('success'));
    }

    public function test_la_devise_d_un_brouillon_est_modifiable_puis_figee_hors_brouillon(): void
    {
        $admin = $this->admin();

        $cycleId = $this->createCycleWithDevise('EUR', $this->eurSymbole, $this->eurId, 'Brouillon à modifier');

        $payload = [
            'libelle' => 'Brouillon à modifier',
            'montant_cotisation' => 10000,
            'montant_caution' => 5000,
            'periodicite' => 'mensuelle',
            'date_debut' => '2030-01-01',
        ];

        // Un brouillon peut changer de devise.
        $this->actingAs($admin, 'web')
            ->put("/cycles/{$cycleId}", $payload + ['devise_id' => $this->xofId])
            ->assertRedirect();

        $cycle = DB::table('cycles')->where('id', $cycleId)->first();
        $this->assertSame('XOF', $cycle->devise_code);
        $this->assertSame($this->xofId, (int) $cycle->devise_id);

        // Dès qu'un cycle n'est plus brouillon, l'édition est refusée et la devise reste figée.
        DB::table('cycles')->where('id', $cycleId)->update(['statut' => 'actif']);

        $this->actingAs($admin, 'web')
            ->put("/cycles/{$cycleId}", $payload + ['devise_id' => $this->eurId])
            ->assertRedirect(route('cycles.show', $cycleId))
            ->assertSessionHas('error');

        $cycle = DB::table('cycles')->where('id', $cycleId)->first();
        $this->assertSame('XOF', $cycle->devise_code);
        $this->assertSame($this->xofId, (int) $cycle->devise_id);
    }

    public function test_le_select_de_creation_de_cycle_propose_toutes_les_devises_globales_actives(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'web')
            ->get('/cycles/create')
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cycles/Create')
                ->where('devisesDisponibles', function ($devises) {
                    $codes = collect($devises)->pluck('code')->all();

                    return in_array('XOF', $codes, true) && in_array('EUR', $codes, true);
                })
            );
    }

    public function test_un_modele_de_caution_porte_la_devise_choisie(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'web')
            ->post('/administration/modeles-cautions', [
                'nom' => 'Caution EUR',
                'montant' => 250,
                'description' => 'Caution libellée en euros',
                'devise_id' => $this->eurId,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $modele = DB::table('modeles_cautions')->where('nom', 'Caution EUR')->first();

        $this->assertNotNull($modele);
        $this->assertSame($this->eurId, (int) $modele->devise_id);
    }

    public function test_un_modele_de_caution_refuse_une_devise_desactivee_pour_l_association(): void
    {
        $admin = $this->admin();

        DB::table('association_devises')->insert([
            'association_id' => $this->associationId,
            'devise_id' => $this->eurId,
            'est_actif' => false,
            'est_defaut' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($admin, 'web')
            ->post('/administration/modeles-cautions', [
                'nom' => 'Caution EUR refusée',
                'montant' => 250,
                'devise_id' => $this->eurId,
            ])
            ->assertSessionHasErrors('devise_id');

        $this->assertSame(
            0,
            DB::table('modeles_cautions')->where('nom', 'Caution EUR refusée')->count()
        );
    }

    public function test_la_page_penalites_regroupe_les_montants_dus_par_devise(): void
    {
        $admin = $this->admin();
        $memberId = $this->createMember();

        $cycleEur = $this->createCycleWithDevise('EUR', $this->eurSymbole, $this->eurId, 'Cycle EUR pénalités');
        $cycleXof = $this->createCycleWithDevise('XOF', 'FCFA', $this->xofId, 'Cycle XOF pénalités');

        foreach ([[$cycleEur, 4000], [$cycleXof, 2500]] as [$cycleId, $montant]) {
            DB::table('penalites')->insert([
                'association_id' => $this->associationId,
                'membre_id' => $memberId,
                'cycle_id' => $cycleId,
                'montant' => $montant,
                'statut' => 'due',
                'date_application' => '2030-02-01',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($admin, 'web')
            ->get('/penalites')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Penalites/Index')
                ->where('stats.montant_en_attente', 6500)
                ->has('stats.montants_en_attente', 2)
            );
    }
}
