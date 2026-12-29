<?php

namespace Tests\Feature;

use App\Models\Users;
use App\Notifications\TempPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Modules\Association\Models\MemberAccount;
use Modules\Members\Models\MemberIdentityDocument;
use Modules\Members\Models\members as Member;
use Modules\Members\Services\MemberIdentityVerificationService;
use Modules\Members\Services\Ocr\OcrEngineInterface;
use Modules\Members\Services\Ocr\OcrUnavailableException;
use Modules\Members\Services\Ocr\TesseractOcrEngine;
use Tests\TestCase;
use ZipArchive;

class MemberIdentityVerificationRealOcrFlowsTest extends TestCase
{
    use RefreshDatabase;

    private const FIXTURE_DIR = 'tests/Feature/fixtures/ocr';

    protected function setUp(): void
    {
        parent::setUp();

        $binary = (string) config('ocr.tesseract_binary', 'tesseract');
        if (! is_file($binary) || ! is_executable($binary)) {
            $this->markTestSkipped('Tesseract OCR n’est pas installé sur ce serveur.');
        }

        Storage::fake('local');
        Storage::fake('public');
        config()->set('ocr.driver', 'tesseract');
        config()->set('ocr.disk', 'local');
        config()->set('ocr.languages', 'fra+eng');
        config()->set('ocr.required_on_create', true);

        $this->app->instance(OcrEngineInterface::class, new TesseractOcrEngine);
    }

    private function createAssociation(string $nom = 'Assoc OCR Flux'): int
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
            'name' => 'Gestionnaire OCR Flux',
            'email' => "gestionnaire.flux.{$assocId}@ocr.test",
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
            'est_defaut' => true,
            'actif' => true,
        ]);
    }

    private function fixturePath(string $file): string
    {
        $path = base_path(self::FIXTURE_DIR.DIRECTORY_SEPARATOR.$file);
        if (! is_file($path)) {
            $this->markTestSkipped("Fixture OCR manquante : {$file}");
        }

        return $path;
    }

    private function fixtureUpload(string $file, string $uploadName): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($uploadName, (string) file_get_contents($this->fixturePath($file)));
    }

    private function missingBinaryPath(): string
    {
        $path = base_path(self::FIXTURE_DIR.DIRECTORY_SEPARATOR.'tesseract_indisponible.exe');
        $this->assertFileDoesNotExist($path);

        return $path;
    }

    private function assertAucunFichierTemporaire(int $assocId): void
    {
        $this->assertSame([], Storage::disk('local')->files("identity-documents/tmp/{$assocId}"));
    }

    private function assertDocumentPrive(MemberIdentityDocument $document, int $assocId, int $memberId): void
    {
        $prefix = "identity-documents/{$assocId}/{$memberId}/";
        $this->assertStringStartsWith($prefix, (string) $document->recto_path);
        Storage::disk('local')->assertExists($document->recto_path);
        Storage::disk('public')->assertMissing($document->recto_path);

        if ($document->verso_path) {
            $this->assertStringStartsWith($prefix, (string) $document->verso_path);
            Storage::disk('local')->assertExists($document->verso_path);
            Storage::disk('public')->assertMissing($document->verso_path);
        }
    }

    /**
     * @return array{email: string, password: string}
     */
    private function capturerMotDePasseTemporaire(string $email): array
    {
        $password = '';

        Notification::assertSentOnDemand(
            TempPasswordNotification::class,
            function (TempPasswordNotification $notification) use (&$password): bool {
                $property = new \ReflectionProperty($notification, 'tempPassword');
                $password = (string) $property->getValue($notification);

                return true;
            }
        );
        $this->assertNotSame('', $password);

        return ['email' => $email, 'password' => $password];
    }

    /**
     * @param  list<string>  $entetes
     * @param  list<string>  $ligne
     */
    private function construireXlsx(array $entetes, array $ligne): string
    {
        $echapper = static fn (string $valeur): string => htmlspecialchars($valeur, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $construireLigne = static function (array $valeurs, int $numero) use ($echapper): string {
            $cellules = '';
            foreach (array_values($valeurs) as $index => $valeur) {
                $ref = chr(65 + $index).$numero;
                $cellules .= '<c r="'.$ref.'" t="inlineStr"><is><t>'.$echapper((string) $valeur).'</t></is></c>';
            }

            return '<row r="'.$numero.'">'.$cellules.'</row>';
        };

        $feuille = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetData>'.$construireLigne($entetes, 1).$construireLigne($ligne, 2).'</sheetData></worksheet>';

        $types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'</Types>';

        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';

        $classeur = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Membres" sheetId="1" r:id="rId1"/></sheets></workbook>';

        $classeurRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'</Relationships>';

        $path = (string) tempnam(sys_get_temp_dir(), 'gesttontine_xlsx_');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', $types);
        $zip->addFromString('_rels/.rels', $rels);
        $zip->addFromString('xl/workbook.xml', $classeur);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $classeurRels);
        $zip->addFromString('xl/worksheets/sheet1.xml', $feuille);
        $zip->close();

        $contenu = (string) file_get_contents($path);
        unlink($path);

        return $contenu;
    }

    private function lierCompteMembre(Member $member, int $assocId): MemberAccount
    {
        $account = MemberAccount::where('member_id', $member->id)->first()
            ?? MemberAccount::create([
                'member_id' => $member->id,
                'login' => $member->email,
                'password' => bcrypt('Secret123!'),
                'actif' => true,
                'force_password_change' => false,
                'mfa_enabled' => false,
            ]);

        DB::table('member_account_members')->insertOrIgnore([
            'member_account_id' => $account->id,
            'member_id' => $member->id,
            'association_id' => $assocId,
            'actif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $account;
    }

    public function test_correspondance_complete_des_quatre_champs_est_confirmee_avec_tesseract_reel(): void
    {
        $service = $this->app->make(MemberIdentityVerificationService::class);
        $rectoPath = 'ocr_fixture/cni_ambigu.png';
        Storage::disk('local')->put($rectoPath, (string) file_get_contents($this->fixturePath('cni_ambigu.png')));

        $result = $service->verify($rectoPath, null, [
            'nom' => 'Koffi',
            'prenom' => 'Akissi',
            'numero_piece' => 'CI105820',
            'code_piece' => 'CNI',
            'nom_piece' => null,
        ]);

        $this->assertSame(MemberIdentityVerificationService::STATUS_CONFIRMEE, $result['status']);
        $this->assertSame('Correspondance documentaire confirmée.', $result['message']);
        $this->assertSame([
            'nom' => true,
            'prenom' => true,
            'numero_piece' => true,
            'type_piece' => true,
        ], $result['checks']);
        $this->assertSame([], $result['mismatches']);
        $this->assertSame('tesseract', $result['summary']['engine']);
        $this->assertTrue($result['summary']['readable']);
        $this->assertSame(4, $result['summary']['matched_fields']);
        $this->assertSame(4, $result['summary']['total_fields']);
        $this->assertSame('Correspondance documentaire confirmée', $result['summary']['verified_label']);
    }

    public function test_comparaison_stricte_du_numero_rejette_toute_substitution_ambiguet(): void
    {
        $service = $this->app->make(MemberIdentityVerificationService::class);
        $rectoPath = 'ocr_fixture/cni_ambigu.png';
        Storage::disk('local')->put($rectoPath, (string) file_get_contents($this->fixturePath('cni_ambigu.png')));

        /** @var list<string> $numerosAmbigus */
        $numerosAmbigus = [
            'CII05820',   // 1 → I
            'CI1O5820',   // 0 → O
            'CI10S820',   // 5 → S
            'CI105B20',   // 8 → B
            'CI10582',    // tronqué d'un caractère
            'CI1058200',  // allongé d'un caractère
            '105820',     // sous-chaîne sans préfixe
        ];

        foreach ($numerosAmbigus as $numeroDeclare) {
            $result = $service->verify($rectoPath, null, [
                'nom' => 'Koffi',
                'prenom' => 'Akissi',
                'numero_piece' => $numeroDeclare,
                'code_piece' => 'CNI',
                'nom_piece' => null,
            ]);

            $this->assertSame(MemberIdentityVerificationService::STATUS_ECHOUEE, $result['status'], "Numéro « {$numeroDeclare} » ne doit pas être validé.");
            $this->assertFalse($result['checks']['numero_piece'], "Numéro « {$numeroDeclare} » ne doit pas correspondre.");
            $this->assertTrue($result['checks']['nom']);
            $this->assertTrue($result['checks']['prenom']);
            $this->assertTrue($result['checks']['type_piece']);
            $this->assertArrayHasKey('numero_piece_identite', $result['mismatches']);
        }
    }

    public function test_document_blanc_reel_est_illisible_sans_aucune_correspondance(): void
    {
        $service = $this->app->make(MemberIdentityVerificationService::class);
        $rectoPath = 'ocr_fixture/document_illisible_blanc.png';
        Storage::disk('local')->put($rectoPath, (string) file_get_contents($this->fixturePath('document_illisible_blanc.png')));

        $result = $service->verify($rectoPath, null, [
            'nom' => 'Koffi',
            'prenom' => 'Akissi',
            'numero_piece' => 'CI105820',
            'code_piece' => 'CNI',
            'nom_piece' => null,
        ]);

        $this->assertSame(MemberIdentityVerificationService::STATUS_ILLISIBLE, $result['status']);
        $this->assertSame([
            'nom' => false,
            'prenom' => false,
            'numero_piece' => false,
            'type_piece' => false,
        ], $result['checks']);
        $this->assertFalse($result['summary']['readable']);
        $this->assertSame(0, $result['summary']['matched_fields']);
        $this->assertSame('Document illisible', $result['summary']['verified_label']);
        $this->assertArrayHasKey('recto', $result['mismatches']);
    }

    public function test_moteur_tesseract_indisponible_sur_fichier_lisible_leve_ocr_unavailable_exception(): void
    {
        config()->set('ocr.tesseract_binary', $this->missingBinaryPath());

        $engine = $this->app->make(OcrEngineInterface::class);
        try {
            $engine->extractText($this->fixturePath('cni_ambigu.png'));
            $this->fail('Une OcrUnavailableException était attendue lorsque le binaire Tesseract est absent.');
        } catch (OcrUnavailableException $exception) {
            $this->assertStringContainsString('indisponible', $exception->getMessage());
        }

        $service = $this->app->make(MemberIdentityVerificationService::class);
        $rectoPath = 'ocr_fixture/cni_ambigu.png';
        Storage::disk('local')->put($rectoPath, (string) file_get_contents($this->fixturePath('cni_ambigu.png')));

        $this->expectException(OcrUnavailableException::class);
        $service->verify($rectoPath, null, [
            'nom' => 'Koffi',
            'prenom' => 'Akissi',
            'numero_piece' => 'CI105820',
            'code_piece' => 'CNI',
        ]);
    }

    public function test_creation_manuelle_avec_documents_reels_confirme_et_envoie_mot_de_passe_temporaire(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();
        $email = 'akissi.creation@example.test';

        $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'Koffi',
                'prenom' => 'Akissi',
                'email' => $email,
                'telephone' => '+2250700123490',
                'pays_residence' => 'CI',
                'adresse' => 'Abidjan, Cocody',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI105820',
                'recto' => $this->fixtureUpload('cni_ambigu.png', 'recto.png'),
                'verso' => $this->fixtureUpload('cni_ambigu.png', 'verso.png'),
            ])
            ->assertRedirect(route('members.index'));

        $member = Member::withoutGlobalScopes()->where('email', $email)->firstOrFail();
        $this->assertSame(MemberIdentityVerificationService::STATUS_CONFIRMEE, $member->verification_documentaire_statut);
        $this->assertSame('CNI', $member->type_piece_identite);
        $this->assertSame('CI105820', $member->numero_piece_identite);

        $document = MemberIdentityDocument::withoutGlobalScopes()->where('member_id', $member->id)->firstOrFail();
        $this->assertSame(MemberIdentityVerificationService::STATUS_CONFIRMEE, $document->verification_status);
        $this->assertSame(4, $document->ocr_result['matched_fields']);
        $this->assertDocumentPrive($document, $assocId, (int) $member->id);
        $this->assertAucunFichierTemporaire($assocId);

        $account = MemberAccount::where('member_id', $member->id)->firstOrFail();
        $this->assertSame($email, $account->login);
        $this->assertTrue($account->actif);
        $this->assertTrue($account->force_password_change);
        $this->assertTrue($account->mfa_enabled);

        $captured = $this->capturerMotDePasseTemporaire($email);
        Notification::assertSentTimes(TempPasswordNotification::class, 1);
        $this->assertTrue(Hash::check($captured['password'], $account->password));
        $this->assertNotNull($account->temporary_password_expires_at);
    }

    public function test_creation_passeport_sans_verso_avec_ocr_reel_confirme_et_active_le_compte(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();
        $email = 'jean.passeport.reel@example.test';

        $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'Kouassi',
                'prenom' => 'Jean',
                'email' => $email,
                'telephone' => '+2250700123491',
                'pays_residence' => 'CI',
                'adresse' => 'Abidjan',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'PASSEPORT',
                'numero_piece_identite' => 'AB123456',
                'recto' => $this->fixtureUpload('passport_jean.png', 'passport.png'),
            ])
            ->assertRedirect(route('members.index'));

        $member = Member::withoutGlobalScopes()->where('email', $email)->firstOrFail();
        $this->assertSame(MemberIdentityVerificationService::STATUS_CONFIRMEE, $member->verification_documentaire_statut);

        $document = MemberIdentityDocument::withoutGlobalScopes()->where('member_id', $member->id)->firstOrFail();
        $this->assertNull($document->verso_path);
        $this->assertDocumentPrive($document, $assocId, (int) $member->id);
        $this->assertAucunFichierTemporaire($assocId);

        $account = MemberAccount::where('member_id', $member->id)->firstOrFail();
        $captured = $this->capturerMotDePasseTemporaire($email);
        $this->assertTrue(Hash::check($captured['password'], $account->password));
    }

    public function test_numero_ambiguu_declare_bloque_la_creation_meme_avec_document_reel_lisible(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();

        $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'Koffi',
                'prenom' => 'Akissi',
                'email' => 'akissi.ambiguu@example.test',
                'telephone' => '+2250700123492',
                'pays_residence' => 'CI',
                'adresse' => 'Abidjan',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI10S820',
                'recto' => $this->fixtureUpload('cni_ambigu.png', 'recto.png'),
                'verso' => $this->fixtureUpload('cni_ambigu.png', 'verso.png'),
            ])
            ->assertSessionHasErrors('numero_piece_identite');

        $this->assertDatabaseMissing('members', ['email' => 'akissi.ambiguu@example.test']);
        $this->assertDatabaseMissing('member_accounts', ['login' => 'akissi.ambiguu@example.test']);
        $this->assertAucunFichierTemporaire($assocId);
        Notification::assertNothingSent();
    }

    public function test_type_piece_incoherent_avec_document_reel_est_refuse(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();

        $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'Kouassi',
                'prenom' => 'Jean',
                'email' => 'jean.type.incoherent@example.test',
                'telephone' => '+2250700123493',
                'pays_residence' => 'CI',
                'adresse' => 'Abidjan',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'AB123456',
                'recto' => $this->fixtureUpload('passport_jean.png', 'recto.png'),
                'verso' => $this->fixtureUpload('passport_jean.png', 'verso.png'),
            ])
            ->assertSessionHasErrors('type_piece_identite');

        $this->assertDatabaseMissing('members', ['email' => 'jean.type.incoherent@example.test']);
        $this->assertDatabaseMissing('member_accounts', ['login' => 'jean.type.incoherent@example.test']);
        $this->assertAucunFichierTemporaire($assocId);
        Notification::assertNothingSent();
    }

    public function test_document_reel_illisible_bloque_la_creation_et_nettoie_les_temporaires(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();

        $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'Koffi',
                'prenom' => 'Akissi',
                'email' => 'akissi.illisible@example.test',
                'telephone' => '+2250700123494',
                'pays_residence' => 'CI',
                'adresse' => 'Abidjan',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI105820',
                'recto' => $this->fixtureUpload('document_illisible_blanc.png', 'recto.png'),
                'verso' => $this->fixtureUpload('document_illisible_blanc.png', 'verso.png'),
            ])
            ->assertSessionHasErrors('recto');

        $this->assertDatabaseMissing('members', ['email' => 'akissi.illisible@example.test']);
        $this->assertDatabaseMissing('member_accounts', ['login' => 'akissi.illisible@example.test']);
        $this->assertAucunFichierTemporaire($assocId);
        Notification::assertNothingSent();
    }

    public function test_ocr_reel_indisponible_bloque_la_creation_et_nettoie_les_temporaires(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();
        config()->set('ocr.tesseract_binary', $this->missingBinaryPath());

        $response = $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'Koffi',
                'prenom' => 'Akissi',
                'email' => 'akissi.indisponible@example.test',
                'telephone' => '+2250700123495',
                'pays_residence' => 'CI',
                'adresse' => 'Abidjan',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI105820',
                'recto' => $this->fixtureUpload('cni_ambigu.png', 'recto.png'),
                'verso' => $this->fixtureUpload('cni_ambigu.png', 'verso.png'),
            ]);

        $response->assertSessionHasErrors('recto');
        $this->assertStringContainsString('indisponible', (string) session('errors')->first('recto'));
        $this->assertDatabaseMissing('members', ['email' => 'akissi.indisponible@example.test']);
        $this->assertDatabaseMissing('member_accounts', ['login' => 'akissi.indisponible@example.test']);
        $this->assertAucunFichierTemporaire($assocId);
        Notification::assertNothingSent();
    }

    public function test_import_xlsx_provisoire_puis_verification_ocr_reelle_active_compte_et_envoie_email(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $this->ensureStatutMembreActif();
        $email = 'akissi.import.reel@example.test';

        $xlsx = $this->construireXlsx(
            ['nom', 'prenom', 'telephone', 'pays_residence', 'email', 'adresse', 'date_adhesion', 'statut', 'categorie_membre', 'type_piece_identite', 'numero_piece_identite'],
            ['Koffi', 'Akissi', '+2250700123496', 'CI', $email, 'Abidjan', '2026-01-15', 'actif', '', 'CNI', 'CI105820']
        );

        $this->actingAs($gestionnaire, 'web')
            ->post('/members/import', [
                'fichier' => UploadedFile::fake()->createWithContent('membres.xlsx', $xlsx),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $member = Member::withoutGlobalScopes()->where('email', $email)->firstOrFail();
        $this->assertSame(MemberIdentityVerificationService::STATUS_EN_ATTENTE, $member->verification_documentaire_statut);
        $this->assertDatabaseMissing('member_accounts', ['member_id' => $member->id]);
        Notification::assertNothingSent();

        // Première tentative : numéro ambigu (S au lieu de 5) → échec documentaire sans activation.
        $this->actingAs($gestionnaire, 'web')
            ->post("/members/{$member->id}/documents/verifier", [
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI10S820',
                'recto' => $this->fixtureUpload('cni_ambigu.png', 'recto.png'),
                'verso' => $this->fixtureUpload('cni_ambigu.png', 'verso.png'),
            ])
            ->assertSessionHasErrors('numero_piece_identite');

        $member->refresh();
        $this->assertSame(MemberIdentityVerificationService::STATUS_ECHOUEE, $member->verification_documentaire_statut);
        $this->assertDatabaseMissing('member_accounts', ['member_id' => $member->id]);
        $this->assertDatabaseHas('member_identity_documents', [
            'member_id' => $member->id,
            'verification_status' => MemberIdentityVerificationService::STATUS_ECHOUEE,
            'recto_path' => null,
        ]);
        Notification::assertNothingSent();
        $this->assertAucunFichierTemporaire($assocId);

        // Seconde tentative : correspondance complète → activation et envoi du mot de passe temporaire.
        $this->actingAs($gestionnaire, 'web')
            ->post("/members/{$member->id}/documents/verifier", [
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI105820',
                'recto' => $this->fixtureUpload('cni_ambigu.png', 'recto.png'),
                'verso' => $this->fixtureUpload('cni_ambigu.png', 'verso.png'),
            ])
            ->assertSessionHas('success', 'Correspondance documentaire confirmée. Les informations correspondent au document fourni.');

        $member->refresh();
        $this->assertSame(MemberIdentityVerificationService::STATUS_CONFIRMEE, $member->verification_documentaire_statut);
        $this->assertSame('Koffi', $member->nom);
        $this->assertSame('Akissi', $member->prenom);
        $this->assertSame('CNI', $member->type_piece_identite);
        $this->assertSame('CI105820', $member->numero_piece_identite);

        $document = MemberIdentityDocument::withoutGlobalScopes()
            ->where('member_id', $member->id)
            ->where('verification_status', MemberIdentityVerificationService::STATUS_CONFIRMEE)
            ->firstOrFail();
        $this->assertSame(4, $document->ocr_result['matched_fields']);
        $this->assertDocumentPrive($document, $assocId, (int) $member->id);
        $this->assertAucunFichierTemporaire($assocId);

        $account = MemberAccount::where('member_id', $member->id)->firstOrFail();
        $this->assertSame($email, $account->login);
        $this->assertTrue($account->actif);
        $this->assertTrue($account->force_password_change);

        $captured = $this->capturerMotDePasseTemporaire($email);
        Notification::assertSentTimes(TempPasswordNotification::class, 1);
        $this->assertTrue(Hash::check($captured['password'], $account->password));
        $this->assertNotNull($account->temporary_password_expires_at);
    }

    public function test_documents_ocr_reels_sont_privés_et_isolés_par_association_et_par_membre(): void
    {
        Notification::fake();

        $assocA = $this->createAssociation('Assoc OCR A');
        $assocB = $this->createAssociation('Assoc OCR B');
        $gestionnaireA = $this->createGestionnaire($assocA);
        $gestionnaireB = $this->createGestionnaire($assocB);
        $statutId = $this->ensureStatutMembreActif();

        $this->actingAs($gestionnaireA, 'web')
            ->post('/members', [
                'nom' => 'Koffi',
                'prenom' => 'Akissi',
                'email' => 'akissi.a@example.test',
                'telephone' => '+2250700123497',
                'pays_residence' => 'CI',
                'adresse' => 'Abidjan',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI105820',
                'recto' => $this->fixtureUpload('cni_ambigu.png', 'recto.png'),
                'verso' => $this->fixtureUpload('cni_ambigu.png', 'verso.png'),
            ])
            ->assertRedirect(route('members.index'));

        $memberA = Member::withoutGlobalScopes()->where('email', 'akissi.a@example.test')->firstOrFail();
        $documentA = MemberIdentityDocument::withoutGlobalScopes()->where('member_id', $memberA->id)->firstOrFail();
        $this->assertDocumentPrive($documentA, $assocA, (int) $memberA->id);

        $this->actingAs($gestionnaireA, 'web')
            ->get("/members/{$memberA->id}/documents/{$documentA->id}/recto")
            ->assertOk();
        $this->actingAs($gestionnaireA, 'web')
            ->get("/members/{$memberA->id}/documents/{$documentA->id}/verso")
            ->assertOk();

        $this->actingAs($gestionnaireB, 'web')
            ->get("/members/{$memberA->id}/documents/{$documentA->id}/recto")
            ->assertForbidden();
        $this->actingAs($gestionnaireB, 'web')
            ->post("/members/{$memberA->id}/documents/verifier", [
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI105820',
                'recto' => $this->fixtureUpload('cni_ambigu.png', 'recto.png'),
                'verso' => $this->fixtureUpload('cni_ambigu.png', 'verso.png'),
            ])
            ->assertForbidden();

        $accountA = $this->lierCompteMembre($memberA, $assocA);
        $accountA->forceFill(['force_password_change' => false, 'mfa_enabled' => false])->save();
        Auth::forgetGuards();
        $this->actingAs($accountA, 'member')
            ->withSession([
                'active_association_id' => $assocA,
                'active_member_association_id' => $assocA,
            ])
            ->get("/membre/profil/documents-identite/{$documentA->id}/recto")
            ->assertOk();
        $this->actingAs($accountA, 'member')
            ->withSession([
                'active_association_id' => $assocA,
                'active_member_association_id' => $assocA,
            ])
            ->get("/membre/profil/documents-identite/{$documentA->id}/verso")
            ->assertOk();

        $memberB = Member::create([
            'association_id' => $assocB,
            'nom' => 'Bamba',
            'prenom' => 'Paul',
            'email' => 'paul.b@example.test',
            'telephone' => '+2250700123498',
            'pays_residence' => 'CI',
            'adresse' => 'Bouaké',
            'date_adhesion' => now()->toDateString(),
            'statut' => 'actif',
            'statut_id' => $statutId,
            'en_attente_rattachement' => false,
        ]);
        $accountB = $this->lierCompteMembre($memberB, $assocB);
        Auth::forgetGuards();
        $this->actingAs($accountB, 'member')
            ->withSession([
                'active_association_id' => $assocB,
                'active_member_association_id' => $assocB,
            ])
            ->get("/membre/profil/documents-identite/{$documentA->id}/recto")
            ->assertForbidden();
    }
}
