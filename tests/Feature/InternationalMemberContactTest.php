<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Association\Models\MemberAccount;
use Tests\TestCase;

class InternationalMemberContactTest extends TestCase
{
    use RefreshDatabase;

    private int $associationId;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('ocr.required_on_create', false);

        $this->associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Internationale',
            'statut' => 'en_activite',
        ]);
    }

    private function createGestionnaire(): Users
    {
        $roleId = DB::table('roles')->insertGetId([
            'association_id' => $this->associationId,
            'nom' => 'responsable_operations',
            'statut' => true,
            'est_defaut' => false,
        ]);

        foreach (['creer_membre', 'modifier_membre', 'voir_membres'] as $permissionName) {
            $permissionId = DB::table('permissions')
                ->whereNull('association_id')
                ->where('nom', $permissionName)
                ->value('id');

            if ($permissionId) {
                DB::table('roles_permissions')->insert([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }

        return Users::create([
            'association_id' => $this->associationId,
            'role_id' => $roleId,
            'name' => 'Gestionnaire',
            'email' => 'gestionnaire@example.test',
            'password' => bcrypt('secret'),
            'role' => 'responsable_operations',
        ]);
    }

    private function createStatutActif(): int
    {
        return DB::table('statuts_membres')->insertGetId([
            'association_id' => null,
            'code_statut' => 'actif',
            'description_statut' => 'Actif',
            'est_defaut' => true,
            'actif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'nom' => 'Kouassi',
            'prenom' => 'Jean',
            'email' => 'jean.kouassi@example.test',
            'telephone' => '+2250701992231',
            'pays_residence' => 'CI',
            'adresse' => 'Abidjan',
            'date_adhesion' => '2026-01-15',
            'statut_id' => $this->createStatutActif(),
        ], $overrides);
    }

    public function test_creation_avec_pays_residence_independant_du_pays_du_telephone(): void
    {
        $admin = $this->createGestionnaire();

        $this->actingAs($admin, 'web')
            ->post('/members', $this->payload([
                'pays_residence' => 'FR',
                'telephone' => '+225 07 01 99 22 31',
            ]))
            ->assertRedirect();

        $this->assertDatabaseHas('members', [
            'email' => 'jean.kouassi@example.test',
            'pays_residence' => 'FR',
            'telephone' => '+2250701992231',
        ]);
    }

    public function test_creation_accepte_differentes_longueurs_internationales_et_refuse_invalide(): void
    {
        $admin = $this->createGestionnaire();

        $this->actingAs($admin, 'web')
            ->post('/members', $this->payload([
                'email' => 'fr@example.test',
                'pays_residence' => 'CI',
                'telephone' => '+33612345678',
            ]))
            ->assertRedirect();

        $this->assertDatabaseHas('members', [
            'email' => 'fr@example.test',
            'pays_residence' => 'CI',
            'telephone' => '+33612345678',
        ]);

        $this->actingAs($admin, 'web')
            ->post('/members', $this->payload([
                'email' => 'invalide@example.test',
                'telephone' => '+33612345',
            ]))
            ->assertSessionHasErrors('telephone');

        $this->assertDatabaseMissing('members', ['email' => 'invalide@example.test']);
    }

    public function test_creation_rapide_depuis_cycle_utilise_la_meme_validation_et_normalisation(): void
    {
        $admin = $this->createGestionnaire();

        $this->actingAs($admin, 'web')
            ->postJson('/members', $this->payload([
                'pays_residence' => 'SN',
                'telephone' => '00 221 77 123 45 67',
            ]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('member.pays_residence', 'SN')
            ->assertJsonPath('member.telephone', '+221771234567');

        $this->assertDatabaseHas('members', ['telephone' => '+221771234567', 'pays_residence' => 'SN']);
    }

    public function test_ancien_numero_local_inchange_ne_bloque_pas_la_modification_d_un_autre_champ(): void
    {
        $admin = $this->createGestionnaire();
        $statutId = $this->createStatutActif();
        $memberId = DB::table('members')->insertGetId([
            'association_id' => $this->associationId,
            'nom' => 'Konan',
            'prenom' => 'Estelle',
            'email' => 'estelle@example.test',
            'telephone' => '0502334455',
            'adresse' => 'Ancienne adresse',
            'date_adhesion' => '2026-01-01',
            'statut' => 'actif',
            'statut_id' => $statutId,
        ]);

        $this->actingAs($admin, 'web')
            ->put('/members/'.$memberId, [
                'nom' => 'Konan',
                'prenom' => 'Estelle',
                'telephone' => '0502334455',
                'pays_residence' => 'CI',
                'email' => 'estelle@example.test',
                'adresse' => 'Nouvelle adresse',
                'date_adhesion' => '2026-01-01',
                'statut_id' => $statutId,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('members', [
            'id' => $memberId,
            'telephone' => '0502334455',
            'pays_residence' => 'CI',
            'adresse' => 'Nouvelle adresse',
        ]);
    }

    public function test_changer_pays_residence_seul_n_ecrase_pas_un_numero_existant(): void
    {
        $admin = $this->createGestionnaire();
        $statutId = $this->createStatutActif();
        $memberId = DB::table('members')->insertGetId([
            'association_id' => $this->associationId,
            'nom' => 'Diallo',
            'prenom' => 'Mamadou',
            'email' => 'mamadou@example.test',
            'telephone' => '+2250701992231',
            'pays_residence' => 'CI',
            'adresse' => 'Abidjan',
            'date_adhesion' => '2026-01-01',
            'statut' => 'actif',
            'statut_id' => $statutId,
        ]);

        $this->actingAs($admin, 'web')
            ->put('/members/'.$memberId, [
                'nom' => 'Diallo',
                'prenom' => 'Mamadou',
                'telephone' => '+2250701992231',
                'pays_residence' => 'FR',
                'email' => 'mamadou@example.test',
                'adresse' => 'Abidjan',
                'date_adhesion' => '2026-01-01',
                'statut_id' => $statutId,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('members', [
            'id' => $memberId,
            'pays_residence' => 'FR',
            'telephone' => '+2250701992231',
        ]);
    }

    public function test_profil_membre_accepte_telephone_international_et_pays_residence(): void
    {
        $associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Profil',
            'statut' => 'en_activite',
        ]);
        $memberId = DB::table('members')->insertGetId([
            'association_id' => $associationId,
            'nom' => 'Blaise',
            'prenom' => 'Pascal',
            'email' => 'pascal@example.test',
            'telephone' => '0102232526',
            'adresse' => 'Marcory',
            'date_adhesion' => '2026-01-01',
            'statut' => 'actif',
        ]);
        $compte = MemberAccount::create([
            'member_id' => $memberId,
            'login' => 'pascal@example.test',
            'password' => bcrypt('MotDePasse123!'),
            'actif' => true,
        ]);

        $this->actingAs($compte, 'member')
            ->post('/membre/profil', [
                'nom' => 'Blaise',
                'prenom' => 'Pascal',
                'telephone' => '+33612345678',
                'pays_residence' => 'FR',
                'adresse' => 'Paris',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('members', [
            'id' => $memberId,
            'telephone' => '+33612345678',
            'pays_residence' => 'FR',
            'adresse' => 'Paris',
        ]);
    }

    public function test_profil_membre_conserve_ancien_numero_local_si_inchange(): void
    {
        $associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Profil',
            'statut' => 'en_activite',
        ]);
        $memberId = DB::table('members')->insertGetId([
            'association_id' => $associationId,
            'nom' => 'Blaise',
            'prenom' => 'Pascal',
            'email' => 'pascal@example.test',
            'telephone' => '0102232526',
            'adresse' => 'Marcory',
            'date_adhesion' => '2026-01-01',
            'statut' => 'actif',
        ]);
        $compte = MemberAccount::create([
            'member_id' => $memberId,
            'login' => 'pascal@example.test',
            'password' => bcrypt('MotDePasse123!'),
            'actif' => true,
        ]);

        $this->actingAs($compte, 'member')
            ->post('/membre/profil', [
                'nom' => 'Blaise',
                'prenom' => 'Pascal',
                'telephone' => '0102232526',
                'pays_residence' => 'CI',
                'adresse' => 'Cocody',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('members', [
            'id' => $memberId,
            'telephone' => '0102232526',
            'pays_residence' => 'CI',
            'adresse' => 'Cocody',
        ]);
    }

    public function test_modele_excel_inclut_pays_residence_et_exemples_internationaux_en_texte(): void
    {
        $admin = $this->createGestionnaire();

        $response = $this->actingAs($admin, 'web')->get('/members/template');
        $response->assertSuccessful();

        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $zip->open($path);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertStringContainsString('pays_residence', $sheet);
        $this->assertStringContainsString('+2250701992231', $sheet);
        $this->assertStringContainsString('+33612345678', $sheet);
        $this->assertStringContainsString('t="inlineStr"', $sheet);
    }

    public function test_import_international_avec_pays_residence_independant_et_erreurs_ligne(): void
    {
        $admin = $this->createGestionnaire();
        $this->createStatutActif();

        $csv = implode("\n", [
            'nom;prenom;telephone;email;adresse;date_adhesion;statut;pays_residence',
            'Kouassi;Jean;+2250701992231;jean@example.test;Abidjan;2026-01-15;actif;FR',
            'Dupont;Marie;+33612345678;marie@example.test;Paris;2026-01-15;actif;CI',
            'Erreur;Pays;+2250701112233;erreur-pays@example.test;Abidjan;2026-01-15;actif;ZZ',
            'Erreur;Tel;0701992231;erreur-tel@example.test;Paris;2026-01-15;actif;FR',
        ]);

        $file = UploadedFile::fake()->createWithContent('membres.csv', $csv);

        $this->actingAs($admin, 'web')
            ->post('/members/import', ['fichier' => $file])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('members', [
            'email' => 'jean@example.test',
            'telephone' => '+2250701992231',
            'pays_residence' => 'FR',
        ]);
        $this->assertDatabaseHas('members', [
            'email' => 'marie@example.test',
            'telephone' => '+33612345678',
            'pays_residence' => 'CI',
        ]);
        $this->assertDatabaseMissing('members', ['email' => 'erreur-pays@example.test']);
        $this->assertDatabaseMissing('members', ['email' => 'erreur-tel@example.test']);

        $message = (string) session('success');
        $this->assertStringContainsString('ligne 4', $message);
        $this->assertStringContainsString('pays de résidence', $message);
        $this->assertStringContainsString('ligne 5', $message);
        $this->assertStringContainsString('sans indicatif international', $message);
    }
}
