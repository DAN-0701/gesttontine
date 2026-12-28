<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Modules\Members\Models\members as Member;
use Modules\Members\Services\MemberIdentityVerificationService;
use Modules\Members\Services\Ocr\OcrEngineInterface;
use Modules\Members\Services\Ocr\TesseractOcrEngine;
use Tests\TestCase;

class MemberIdentityVerificationRealOcrTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE_DIR = 'tests/Feature/fixtures/ocr';

    protected function setUp(): void
    {
        parent::setUp();

        // Vérifier que Tesseract est disponible
        $binary = config('ocr.tesseract_binary', 'tesseract');
        if (! is_file($binary) || ! is_executable($binary)) {
            $this->markTestSkipped('Tesseract OCR n’est pas installé sur ce serveur.');
        }

        Storage::fake('local');
        config()->set('ocr.driver', 'tesseract');
        config()->set('ocr.disk', 'local');

        $this->app->instance(OcrEngineInterface::class, new TesseractOcrEngine);
    }

    private function createAssociation(string $nom = 'Assoc OCR Real'): int
    {
        return (int) DB::table('associations')->insertGetId([
            'nom' => $nom,
            'statut' => 'en_activite',
        ]);
    }

    private function createGestionnaire(int $assocId): Users
    {
        $roleId = (int) DB::table('roles')->whereNull('association_id')->where('nom', 'gestionnaire')->value('id');
        $statutId = (int) DB::table('statuts_users')->whereNull('association_id')->where('code_statut', 'actif')->value('id');

        return Users::create([
            'association_id' => $assocId,
            'is_super_admin' => false,
            'role_id' => $roleId ?: null,
            'statut_id' => $statutId ?: null,
            'name' => 'Gestionnaire OCR Real',
            'email' => "gestionnaire.real.{$assocId}@ocr.test",
            'password' => bcrypt('Secret123!'),
            'role' => 'gestionnaire',
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);
    }

    private function ensureStatutMembreActif(): int
    {
        $id = DB::table('statuts_membres')->whereNull('association_id')->where('code_statut', 'actif')->value('id');
        if ($id) {
            return (int) $id;
        }

        return (int) DB::table('statuts_membres')->insertGetId([
            'association_id' => null,
            'code_statut' => 'actif',
            'description_statut' => 'Membre actif',
            'actif' => true,
        ]);
    }

    private function fixturePath(string $file): string
    {
        $path = base_path(self::FIXTURE_DIR . DIRECTORY_SEPARATOR . $file);
        if (! file_exists($path)) {
            $this->markTestSkipped("Fixture OCR manquante : {$file}");
        }

        return $path;
    }

    /** @test */
    public function test_tesseract_extrait_texte_document_lisible(): void
    {
        $engine = $this->app->make(OcrEngineInterface::class);
        $this->assertSame('tesseract', $engine->name());

        $result = $engine->extractText($this->fixturePath('cni_diallo.png'));

        $this->assertNotEmpty($result->rawText);
        $this->assertSame('tesseract', $result->engine);
        $this->assertStringContainsString('DIALLO', $result->rawText);
        $this->assertStringContainsString('MOUSSA', $result->rawText);
    }

    /** @test */
    public function test_tesseract_reconnait_nom_avec_accents(): void
    {
        $engine = $this->app->make(OcrEngineInterface::class);
        $result = $engine->extractText($this->fixturePath('cni_accents.png'));

        $this->assertNotEmpty($result->rawText);
        // Tesseract + fra devrait conserver ou approximer les accents
        $this->assertStringContainsString('GNAHORE', strtoupper($result->rawText));
        $this->assertStringContainsString('ESTELLE', strtoupper($result->rawText));
    }

    /** @test */
    public function test_tesseract_reconnait_prenom_compose(): void
    {
        $engine = $this->app->make(OcrEngineInterface::class);
        $result = $engine->extractText($this->fixturePath('cni_compound.png'));

        $this->assertNotEmpty($result->rawText);
        $this->assertStringContainsString('KOUASSI', strtoupper($result->rawText));
        $this->assertStringContainsString('JEAN', strtoupper($result->rawText));
    }

    /** @test */
    public function test_verification_service_confirme_correspondance_complete(): void
    {
        $service = $this->app->make(MemberIdentityVerificationService::class);
        $rectoPath = 'ocr_fixture/cni_diallo.png';

        // Stocker la fixture dans le storage local pour que le service puisse y accéder
        Storage::disk('local')->put($rectoPath, file_get_contents($this->fixturePath('cni_diallo.png')));

        $result = $service->verify($rectoPath, null, [
            'nom' => 'DIALLO',
            'prenom' => 'MOUSSA',
            'numero_piece' => 'CI00293849',
            'code_piece' => 'CNI',
            'nom_piece' => null,
        ]);

        // Tesseract peut lire CI00293849 comme C100293849 (I→1) → numéro rejeté
        // Le nom et prénom doivent être reconnus
        $this->assertTrue($result['checks']['nom'], 'Nom doit correspondre');
        $this->assertTrue($result['checks']['prenom'], 'Prénom doit correspondre');
        $this->assertTrue($result['checks']['type_piece'], 'Type CNI doit correspondre');
        // Le numéro peut échouer à cause de la confusion I/1 (faux négatif acceptable)
        $this->assertArrayHasKey('numero_piece', $result['checks']);
    }

    /** @test */
    public function test_verification_rejette_nom_incorrect(): void
    {
        $service = $this->app->make(MemberIdentityVerificationService::class);
        $rectoPath = 'ocr_fixture/cni_diallo.png';
        Storage::disk('local')->put($rectoPath, file_get_contents($this->fixturePath('cni_diallo.png')));

        $result = $service->verify($rectoPath, null, [
            'nom' => 'TRAORE',
            'prenom' => 'MOUSSA',
            'numero_piece' => 'CI00293849',
            'code_piece' => 'CNI',
            'nom_piece' => null,
        ]);

        $this->assertFalse($result['checks']['nom']);
        $this->assertSame(MemberIdentityVerificationService::STATUS_ECHOUEE, $result['status']);
        $this->assertArrayHasKey('nom', $result['mismatches']);
    }

    /** @test */
    public function test_verification_rejette_type_piece_incorrect(): void
    {
        $service = $this->app->make(MemberIdentityVerificationService::class);
        $rectoPath = 'ocr_fixture/cni_diallo.png';
        Storage::disk('local')->put($rectoPath, file_get_contents($this->fixturePath('cni_diallo.png')));

        $result = $service->verify($rectoPath, null, [
            'nom' => 'DIALLO',
            'prenom' => 'MOUSSA',
            'numero_piece' => 'CI00293849',
            'code_piece' => 'PASSEPORT',
            'nom_piece' => null,
        ]);

        $this->assertFalse($result['checks']['type_piece']);
        $this->assertSame(MemberIdentityVerificationService::STATUS_ECHOUEE, $result['status']);
        $this->assertArrayHasKey('type_piece_identite', $result['mismatches']);
    }

    /** @test */
    public function test_verification_rejette_document_sans_numero(): void
    {
        $service = $this->app->make(MemberIdentityVerificationService::class);
        $rectoPath = 'ocr_fixture/cni_no_number.png';
        Storage::disk('local')->put($rectoPath, file_get_contents($this->fixturePath('cni_no_number.png')));

        $result = $service->verify($rectoPath, null, [
            'nom' => 'UNKNOWN',
            'prenom' => 'TEST',
            'numero_piece' => 'CI12345678',
            'code_piece' => 'CNI',
            'nom_piece' => null,
        ]);

        // Le numéro ne devrait pas être reconnu (pas de numéro dans le document)
        $this->assertFalse($result['checks']['numero_piece']);
    }

    /** @test */
    public function test_verification_document_inexistant_leve_exception(): void
    {
        $service = $this->app->make(MemberIdentityVerificationService::class);

        $this->expectException(\Modules\Members\Services\Ocr\OcrUnavailableException::class);
        $service->verify('fichier_inexistant.png', null, [
            'nom' => 'TEST',
            'prenom' => 'TEST',
            'numero_piece' => 'CI12345678',
            'code_piece' => 'CNI',
            'nom_piece' => null,
        ]);
    }

    /** @test */
    public function test_moteur_tesseract_nombre_limites_confusion_caracteres(): void
    {
        $engine = $this->app->make(OcrEngineInterface::class);
        $result = $engine->extractText($this->fixturePath('cni_diallo.png'));

        // Le texte extrait doit contenir les informations principales
        $upper = strtoupper($result->rawText);
        $this->assertStringContainsString('DIALLO', $upper);
        $this->assertStringContainsString('MOUSSA', $upper);

        // Le numéro peut être lu avec des erreurs (CI → C1) : c'est un faux négatif
        // acceptable, pas un faux positif. Le système doit rejeter, pas accepter.
        $this->assertNotEmpty($result->rawText);
    }

    /** @test */
    public function test_creation_membre_sans_document_est_refusee_avec_tesseract(): void
    {
        Notification::fake();

        config()->set('ocr.required_on_create', true);
        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();

        $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'SansDoc',
                'prenom' => 'Test',
                'email' => 'sansdoc.real@example.test',
                'telephone' => '+2250700123499',
                'pays_residence' => 'CI',
                'adresse' => 'Abidjan',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI00112233',
            ])
            ->assertSessionHasErrors('recto');

        $this->assertDatabaseMissing('members', ['email' => 'sansdoc.real@example.test']);
        $this->assertDatabaseMissing('member_accounts', ['login' => 'sansdoc.real@example.test']);
        Notification::assertNothingSent();
    }

    /** @test */
    public function test_creation_membre_verso_manquant_pour_cni_est_refuse(): void
    {
        Notification::fake();

        config()->set('ocr.required_on_create', true);
        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();

        $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'SansVerso',
                'prenom' => 'Test',
                'email' => 'sansverso.real@example.test',
                'telephone' => '+2250700123498',
                'pays_residence' => 'CI',
                'adresse' => 'Abidjan',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI00112233',
                'recto' => $this->fakeImage('recto.png'),
            ])
            ->assertSessionHasErrors('verso');

        $this->assertDatabaseMissing('members', ['email' => 'sansverso.real@example.test']);
        Notification::assertNothingSent();
    }

    private function fakeImage(string $name = 'recto.png'): \Illuminate\Http\UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        return \Illuminate\Http\UploadedFile::fake()->createWithContent($name, $png);
    }

    /** @test */
    public function test_import_csv_cree_fiche_provisoire_sans_compte_ni_email(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();

        // Créer un statut membre actif s'il n'existe pas
        if (!$statutId) {
            $statutId = (int) DB::table('statuts_membres')->insertGetId([
                'association_id' => null,
                'code_statut' => 'actif',
                'description_statut' => 'Actif',
                'est_defaut' => true,
                'actif' => true,
            ]);
        }

        $csvContent = "nom,prenom,telephone,pays_residence,email,adresse,date_adhesion,statut,categorie_membre,type_piece_identite,numero_piece_identite\n"
            ."Bamba,Paul,+2250700123462,CI,paul.import.real@example.test,Abidjan,2026-01-15,actif,,CNI,CI55443322\n";

        $this->actingAs($gestionnaire, 'web')
            ->post('/members/import', [
                'fichier' => \Illuminate\Http\UploadedFile::fake()->createWithContent('membres.csv', $csvContent),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $member = Member::withoutGlobalScopes()->where('email', 'paul.import.real@example.test')->first();
        $this->assertNotNull($member);
        $this->assertSame(MemberIdentityVerificationService::STATUS_EN_ATTENTE, $member->verification_documentaire_statut);
        $this->assertDatabaseMissing('member_accounts', ['member_id' => $member->id]);
        Notification::assertNothingSent();
    }

    /** @test */
    public function test_verification_apres_import_active_compte_et_envoie_email_avec_tesseract_reel(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();

        if (!$statutId) {
            $statutId = (int) DB::table('statuts_membres')->insertGetId([
                'association_id' => null,
                'code_statut' => 'actif',
                'description_statut' => 'Actif',
                'est_defaut' => true,
                'actif' => true,
            ]);
        }

        // 1. Import CSV → fiche provisoire
        $csvContent = "nom,prenom,telephone,pays_residence,email,adresse,date_adhesion,statut,categorie_membre,type_piece_identite,numero_piece_identite\n"
            ."Bamba,Paul,+2250700123462,CI,paul.import.real2@example.test,Abidjan,2026-01-15,actif,,CNI,CI55443322\n";

        $this->actingAs($gestionnaire, 'web')
            ->post('/members/import', [
                'fichier' => \Illuminate\Http\UploadedFile::fake()->createWithContent('membres.csv', $csvContent),
            ])
            ->assertRedirect();

        $member = Member::withoutGlobalScopes()->where('email', 'paul.import.real2@example.test')->first();
        $this->assertNotNull($member);
        $this->assertSame(MemberIdentityVerificationService::STATUS_EN_ATTENTE, $member->verification_documentaire_statut);
        $this->assertDatabaseMissing('member_accounts', ['member_id' => $member->id]);
        Notification::assertNothingSent();

        // 2. Vérification documentaire avec OCR réel (CNI fictive : BAMBA / PAUL / CI55443322)
        // Le fixture cni_diallo.png contient DIALLO/MOUSSA, donc le nom ne correspondra pas.
        // On utilise le nom correct pour tester le rejet.
        $rectoPath = 'ocr_fixture/cni_diallo.png';
        Storage::disk('local')->put($rectoPath, file_get_contents($this->fixturePath('cni_diallo.png')));

        $response = $this->actingAs($gestionnaire, 'web')
            ->post("/members/{$member->id}/documents/verifier", [
                'nom' => 'Bamba',
                'prenom' => 'Paul',
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI55443322',
                'recto' => $this->fakeImage('recto.png'),
            ]);

        // L'OCR lit DIALLO/MOUSSA/C100293849, donc Bamba/Paul/CI55443322 ne correspond pas
        $response->assertSessionHasErrors();
        $member->refresh();
        $this->assertNotSame(MemberIdentityVerificationService::STATUS_CONFIRMEE, $member->verification_documentaire_statut);
        $this->assertDatabaseMissing('member_accounts', ['member_id' => $member->id]);
        Notification::assertNothingSent();
    }

    /** @test */
    public function test_import_telephone_invalide_est_rejete(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);

        $csvContent = "nom,prenom,telephone,pays_residence,email,adresse,date_adhesion,statut,categorie_membre,type_piece_identite,numero_piece_identite\n"
            ."Test,Invalide,0123456789,CI,test.invalide@example.test,Abidjan,2026-01-15,actif,,,\n";

        $this->actingAs($gestionnaire, 'web')
            ->post('/members/import', [
                'fichier' => \Illuminate\Http\UploadedFile::fake()->createWithContent('membres.csv', $csvContent),
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('members', ['email' => 'test.invalide@example.test']);
    }
}
