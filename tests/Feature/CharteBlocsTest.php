<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CharteBlocsTest extends TestCase
{
    use RefreshDatabase;

    private int $associationId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Charte',
            'statut' => 'en_activite',
        ]);
    }

    private function admin(): Users
    {
        return Users::create([
            'association_id' => $this->associationId,
            'name' => 'Administrateur Charte',
            'email' => 'admin-charte@example.test',
            'password' => bcrypt('secret'),
            'role' => 'administrateur',
        ]);
    }

    public function test_la_page_charte_est_accessible_et_modifiable_par_l_admin(): void
    {
        $this->actingAs($this->admin(), 'web')
            ->get('/administration/charte')
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Administration/Charte/Index')
                ->where('canEdit', true)
            );
    }

    public function test_le_bloc_identite_s_enregistre_independamment(): void
    {
        $this->actingAs($this->admin(), 'web')
            ->post('/administration/charte/identite', [
                'nom' => 'Nouveau Nom',
                'numero_depot' => 'DEP-42',
                'adresse' => 'Abidjan',
                'telephone' => '0102030405',
                'email' => 'contact@example.test',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $association = DB::table('associations')->where('id', $this->associationId)->first();
        $this->assertSame('Nouveau Nom', $association->nom);
        $this->assertSame('DEP-42', $association->numero_depot);
        $this->assertSame('Abidjan', $association->adresse);

        // Aucun autre bloc n'a été touché.
        $this->assertDatabaseCount('chartes', 0);
    }

    public function test_le_logo_se_téléverse_puis_se_supprime(): void
    {
        Storage::fake('public');
        $admin = $this->admin();

        $this->actingAs($admin, 'web')
            ->post('/administration/charte/logo', [
                'logo' => UploadedFile::fake()->create('logo.png', 100, 'image/png'),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $logo = DB::table('associations')->where('id', $this->associationId)->value('logo');
        $this->assertNotNull($logo);
        Storage::disk('public')->assertExists($logo);

        $this->actingAs($admin, 'web')
            ->delete('/administration/charte/logo')
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull(DB::table('associations')->where('id', $this->associationId)->value('logo'));
        Storage::disk('public')->assertMissing($logo);
    }

    public function test_la_charte_et_l_organigramme_s_enregistrent_separement(): void
    {
        Storage::fake('public');
        $admin = $this->admin();

        $this->actingAs($admin, 'web')
            ->post('/administration/charte/document', [
                'contenu' => 'Texte de la charte.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $charte = DB::table('chartes')->where('association_id', $this->associationId)->first();
        $this->assertSame('Texte de la charte.', $charte->contenu);
        $this->assertNull($charte->contenu_organigramme);

        $this->actingAs($admin, 'web')
            ->post('/administration/charte/organigramme', [
                'contenu_organigramme' => 'Président : A. Trésorier : B.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $charte = DB::table('chartes')->where('association_id', $this->associationId)->first();
        $this->assertSame('Texte de la charte.', $charte->contenu);
        $this->assertSame('Président : A. Trésorier : B.', $charte->contenu_organigramme);
    }

    public function test_les_informations_administratives_s_enregistrent_independamment(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'web')
            ->post('/administration/charte/informations', [
                'informations_admin' => 'RCCM CI-12345',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(
            'RCCM CI-12345',
            DB::table('associations')->where('id', $this->associationId)->value('informations_admin')
        );

        // Chaque bloc écrit une entrée lisible dans le journal.
        $this->assertDatabaseHas('audit_logs', [
            'association_id' => $this->associationId,
            'action' => 'modification_charte_informations',
        ]);
    }
}
