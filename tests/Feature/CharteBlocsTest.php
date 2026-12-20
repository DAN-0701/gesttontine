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

    private function userWithPermission(string $permission): Users
    {
        $roleName = 'charte_'.str_replace('.', '_', $permission);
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

        $this->assertNotNull($permissionId);
        DB::table('roles_permissions')->insert([
            'role_id' => $roleId,
            'permission_id' => $permissionId,
        ]);

        return Users::create([
            'association_id' => $this->associationId,
            'role_id' => $roleId,
            'name' => $roleName,
            'email' => $roleName.'@example.test',
            'password' => bcrypt('secret'),
            'role' => $roleName,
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

    public function test_les_documents_importes_sont_disponibles_sur_la_page_de_consultation(): void
    {
        Storage::fake('public');
        $admin = $this->admin();

        $this->actingAs($admin, 'web')
            ->post('/administration/charte/document', [
                'doc_charte' => UploadedFile::fake()->create('charte.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->actingAs($admin, 'web')
            ->post('/administration/charte/organigramme', [
                'doc_organigramme' => UploadedFile::fake()->create('organigramme.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $charte = DB::table('chartes')->where('association_id', $this->associationId)->first();
        Storage::disk('public')->assertExists($charte->doc_charte);
        Storage::disk('public')->assertExists($charte->doc_organigramme);

        $this->actingAs($admin, 'web')
            ->get('/administration/charte')
            ->assertSuccessful()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Administration/Charte/Index')
                ->where('charte.doc_charte', $charte->doc_charte)
                ->where('charte.doc_charte_url', asset('storage/'.$charte->doc_charte))
                ->where('charte.doc_organigramme', $charte->doc_organigramme)
                ->where('charte.doc_organigramme_url', asset('storage/'.$charte->doc_organigramme))
            );
    }

    public function test_le_telechargement_des_documents_de_charte_requiert_sa_permission(): void
    {
        Storage::fake('public');
        $admin = $this->admin();

        $this->actingAs($admin, 'web')->post('/administration/charte/document', [
            'doc_charte' => UploadedFile::fake()->create('charte.pdf', 20, 'application/pdf'),
        ]);

        $charte = DB::table('chartes')->where('association_id', $this->associationId)->first();
        $viewer = $this->userWithPermission('voir_charte');
        $downloader = $this->userWithPermission('telecharger_documents_charte');

        $this->actingAs($viewer, 'web')
            ->get('/administration/charte')
            ->assertInertia(fn (Assert $page) => $page->where('canDownloadDocuments', false));

        $this->actingAs($viewer, 'web')
            ->get('/administration/charte/documents/charte/telecharger')
            ->assertForbidden();

        $this->actingAs($downloader, 'web')
            ->get('/administration/charte')
            ->assertInertia(fn (Assert $page) => $page->where('canDownloadDocuments', true));

        $this->actingAs($downloader, 'web')
            ->get('/administration/charte/documents/charte/telecharger')
            ->assertDownload('charte-association.pdf');

        $this->assertNotNull($charte->doc_charte);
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
