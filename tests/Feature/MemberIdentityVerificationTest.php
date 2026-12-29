<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Modules\Association\Models\MemberAccount;
use Modules\Members\Models\MemberIdentityDocument;
use Modules\Members\Models\members as Member;
use Modules\Members\Services\MemberIdentityVerificationService;
use Modules\Members\Services\Ocr\FakeOcrEngine;
use Modules\Members\Services\Ocr\OcrEngineInterface;
use Tests\TestCase;

class MemberIdentityVerificationTest extends TestCase
{
    use RefreshDatabase;

    private FakeOcrEngine $ocr;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config()->set('ocr.driver', 'fake');
        config()->set('ocr.disk', 'local');

        $this->ocr = new FakeOcrEngine;
        $this->app->instance(OcrEngineInterface::class, $this->ocr);
    }

    private function createAssociation(string $nom = 'Assoc OCR'): int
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
            'name' => 'Gestionnaire OCR',
            'email' => "gestionnaire.{$assocId}@ocr.test",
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

    private function fakeImage(string $name = 'cni.png'): UploadedFile
    {
        // Minimal valid 1x1 PNG (no GD extension required)
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($name, $png);
    }

    public function test_creation_manuelle_sans_document_est_refusee(): void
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
                'email' => 'sansdoc@example.test',
                'telephone' => '+2250700123499',
                'pays_residence' => 'CI',
                'adresse' => 'Abidjan',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI00112233',
            ])
            ->assertSessionHasErrors('recto');

        $this->assertDatabaseMissing('members', ['email' => 'sansdoc@example.test']);
        $this->assertDatabaseMissing('member_accounts', ['login' => 'sansdoc@example.test']);
        Notification::assertNothingSent();
    }

    public function test_creation_cni_sans_verso_est_refusee(): void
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
                'email' => 'sansverso@example.test',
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

        $this->assertDatabaseMissing('members', ['email' => 'sansverso@example.test']);
        Notification::assertNothingSent();
    }

    public function test_creation_manuelle_avec_ocr_valide_enregistre_le_membre_et_envoie_email(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();

        $this->ocr->setText("REPUBLIQUE DE COTE D'IVOIRE\nCARTE NATIONALE D'IDENTITE\nNom: GNAHORE\nPrenom: ESTELLE\nN° CI00293849");

        $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'Gnahoré',
                'prenom' => 'Estelle',
                'email' => 'estelle.ocr@example.test',
                'telephone' => '+2250700123456',
                'pays_residence' => 'CI',
                'adresse' => 'Abidjan, Cocody',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI00293849',
                'recto' => $this->fakeImage('recto.png'),
                'verso' => $this->fakeImage('verso.png'),
            ])
            ->assertRedirect(route('members.index'));

        $member = Member::withoutGlobalScopes()->where('email', 'estelle.ocr@example.test')->firstOrFail();
        $this->assertSame(MemberIdentityVerificationService::STATUS_CONFIRMEE, $member->verification_documentaire_statut);

        $doc = MemberIdentityDocument::withoutGlobalScopes()->where('member_id', $member->id)->firstOrFail();
        $this->assertSame(MemberIdentityVerificationService::STATUS_CONFIRMEE, $doc->verification_status);
        $this->assertNotEmpty($doc->recto_path);
        $this->assertNotEmpty($doc->verso_path);
        Storage::disk('local')->assertExists($doc->recto_path);
        Storage::disk('local')->assertExists($doc->verso_path);

        $this->assertDatabaseHas('member_accounts', [
            'member_id' => $member->id,
            'login' => 'estelle.ocr@example.test',
        ]);
        Notification::assertSentTimes(\App\Notifications\TempPasswordNotification::class, 1);
    }

    public function test_creation_passeport_ne_demande_pas_de_verso(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();

        $this->ocr->setText("PASSEPORT\nNom: KOUASSI\nPrenom: JEAN\nNo: AB123456");

        $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'Kouassi',
                'prenom' => 'Jean',
                'email' => 'jean.passport@example.test',
                'telephone' => '+2250700123457',
                'pays_residence' => 'CI',
                'adresse' => 'Abidjan',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'PASSEPORT',
                'numero_piece_identite' => 'AB123456',
                'recto' => $this->fakeImage('passport.png'),
            ])
            ->assertRedirect(route('members.index'));

        $member = Member::withoutGlobalScopes()->where('email', 'jean.passport@example.test')->firstOrFail();
        $doc = MemberIdentityDocument::withoutGlobalScopes()->where('member_id', $member->id)->firstOrFail();
        $this->assertNull($doc->verso_path);
        $this->assertSame(MemberIdentityVerificationService::STATUS_CONFIRMEE, $member->verification_documentaire_statut);
    }

    public function test_numero_piece_incorrect_bloque_la_creation_et_lenvoi_email(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();

        $this->ocr->setText("CARTE NATIONALE D'IDENTITE\nNom: DIALLO\nPrenom: MOUSSA\nN° CI99999999");

        $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'Diallo',
                'prenom' => 'Moussa',
                'email' => 'moussa.fail@example.test',
                'telephone' => '+2250700123458',
                'pays_residence' => 'CI',
                'adresse' => 'Yopougon',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI00001111',
                'recto' => $this->fakeImage('recto.png'),
                'verso' => $this->fakeImage('verso.png'),
            ])
            ->assertSessionHasErrors('numero_piece_identite');

        $this->assertDatabaseMissing('members', ['email' => 'moussa.fail@example.test']);
        $this->assertDatabaseMissing('member_accounts', ['login' => 'moussa.fail@example.test']);
        Notification::assertNothingSent();
    }

    public function test_casse_strictement_respectee_uniquement_sur_le_numero_de_piece(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();

        $this->ocr->setText("CARTE NATIONALE D'IDENTITE\nNom: GNAHORE\nPrenom: ESTELLE\nN° CI00293849");

        // Numéro en minuscules => refusé (casse sensible sur numero_piece_identite)
        $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'gnahoré',
                'prenom' => 'eStElLe',
                'email' => 'casse.fail@example.test',
                'telephone' => '+2250700123461',
                'pays_residence' => 'CI',
                'adresse' => 'Abidjan',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'ci00293849',
                'recto' => $this->fakeImage('recto.png'),
                'verso' => $this->fakeImage('verso.png'),
            ])
            ->assertSessionHasErrors('numero_piece_identite');

        // Même casse sur le numéro, casse différente sur nom/prénom => accepté
        $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'gnahoré',
                'prenom' => 'eStElLe',
                'email' => 'casse.ok@example.test',
                'telephone' => '+2250700123462',
                'pays_residence' => 'CI',
                'adresse' => 'Abidjan',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI00293849',
                'recto' => $this->fakeImage('recto.png'),
                'verso' => $this->fakeImage('verso.png'),
            ])
            ->assertRedirect(route('members.index'));
    }

    public function test_type_piece_autre_accepte_un_document_lisible_si_les_trois_champs_correspondent(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();

        $this->ocr->setText("DOCUMENT FICTIF\nNom: KOUAME\nPrenom: AWA\nN° DOC998877");

        $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'Kouame',
                'prenom' => 'Awa',
                'email' => 'awa.autre@example.test',
                'telephone' => '+2250700123463',
                'pays_residence' => 'CI',
                'adresse' => 'Abidjan',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'AUTRE',
                'numero_piece_identite' => 'DOC998877',
                'recto' => $this->fakeImage('recto.png'),
                'verso' => $this->fakeImage('verso.png'),
            ])
            ->assertRedirect(route('members.index'));

        $this->assertDatabaseHas('members', ['email' => 'awa.autre@example.test']);
    }

    public function test_meme_email_et_telephone_autorises_dans_une_autre_association_mais_refuses_dans_la_meme(): void
    {
        Notification::fake();

        $assocA = $this->createAssociation('Assoc A');
        $assocB = $this->createAssociation('Assoc B');
        $gestionnaireA = $this->createGestionnaire($assocA);
        $gestionnaireB = $this->createGestionnaire($assocB);
        $statutId = $this->ensureStatutMembreActif();

        $this->ocr->setText("CARTE D'IDENTIFICATION\nNom: TRAORE\nPrenom: KOUADIO\nN° TEST-CI-550531");

        $payload = [
            'nom' => 'Traoré',
            'prenom' => 'Kouadio',
            'email' => 'kouadio.multi@example.test',
            'telephone' => '+2250700123490',
            'pays_residence' => 'CI',
            'adresse' => 'Abidjan',
            'date_adhesion' => now()->toDateString(),
            'statut_id' => $statutId,
            'type_piece_identite' => 'CNI',
            'numero_piece_identite' => 'TEST-CI-550531',
        ];

        // Création dans Association A => OK
        $this->actingAs($gestionnaireA, 'web')
            ->post('/members', [...$payload, 'recto' => $this->fakeImage('r1.png'), 'verso' => $this->fakeImage('v1.png')])
            ->assertRedirect(route('members.index'));

        // Doublon dans Association A => refusé
        $this->actingAs($gestionnaireA, 'web')
            ->post('/members', [...$payload, 'recto' => $this->fakeImage('r2.png'), 'verso' => $this->fakeImage('v2.png')])
            ->assertSessionHasErrors(['email', 'telephone']);

        // Même personne dans Association B => OK (fiche indépendante, en attente de rattachement)
        $this->actingAs($gestionnaireB, 'web')
            ->post('/members', [...$payload, 'nom' => 'TRAORE', 'adresse' => 'Bouaké', 'recto' => $this->fakeImage('r3.png'), 'verso' => $this->fakeImage('v3.png')])
            ->assertRedirect(route('members.index'));

        $this->assertSame(2, Member::withoutGlobalScopes()->where('email', 'kouadio.multi@example.test')->count());
        $this->assertDatabaseHas('members', [
            'association_id' => $assocB,
            'email' => 'kouadio.multi@example.test',
            'adresse' => 'Bouaké',
            'en_attente_rattachement' => true,
        ]);
        $this->assertSame(1, MemberAccount::where('login', 'kouadio.multi@example.test')->count());
    }

    public function test_document_illisible_et_ocr_indisponible_bloquent_la_creation(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();

        // Illisible
        $this->ocr->setText('...');
        $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'Yao',
                'prenom' => 'Aya',
                'email' => 'aya.blur@example.test',
                'telephone' => '+2250700123459',
                'pays_residence' => 'CI',
                'adresse' => 'Cocody',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI11223344',
                'recto' => $this->fakeImage('recto.png'),
                'verso' => $this->fakeImage('verso.png'),
            ])
            ->assertSessionHasErrors('recto');
        $this->assertDatabaseMissing('members', ['email' => 'aya.blur@example.test']);

        // Indisponible
        $this->ocr->setUnavailable(true);
        $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'Yao',
                'prenom' => 'Aya',
                'email' => 'aya.down@example.test',
                'telephone' => '+2250700123460',
                'pays_residence' => 'CI',
                'adresse' => 'Cocody',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI11223344',
                'recto' => $this->fakeImage('recto.png'),
                'verso' => $this->fakeImage('verso.png'),
            ])
            ->assertSessionHasErrors('recto');
        $this->assertDatabaseMissing('members', ['email' => 'aya.down@example.test']);
        Notification::assertNothingSent();
    }

    public function test_type_piece_incorrect_bloque_la_creation(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();

        $this->ocr->setText("PERMIS DE CONDUIRE\nNom: KONE\nPrenom: AMINATA\nN° PC887766");

        $this->actingAs($gestionnaire, 'web')
            ->post('/members', [
                'nom' => 'Koné',
                'prenom' => 'Aminata',
                'email' => 'aminata.type@example.test',
                'telephone' => '+2250700123461',
                'pays_residence' => 'CI',
                'adresse' => 'Marcory',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'PC887766',
                'recto' => $this->fakeImage('recto.png'),
                'verso' => $this->fakeImage('verso.png'),
            ])
            ->assertSessionHasErrors('type_piece_identite');

        $this->assertDatabaseMissing('members', ['email' => 'aminata.type@example.test']);
    }

    public function test_verification_apres_import_active_le_compte_et_envoie_email(): void
    {
        Notification::fake();

        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();

        $member = Member::create([
            'association_id' => $assocId,
            'nom' => 'Bamba',
            'prenom' => 'Paul',
            'email' => 'paul.import@example.test',
            'telephone' => '+2250700123462',
            'pays_residence' => 'CI',
            'adresse' => 'Abidjan',
            'date_adhesion' => now()->toDateString(),
            'statut' => 'actif',
            'statut_id' => $statutId,
            'verification_documentaire_statut' => MemberIdentityVerificationService::STATUS_EN_ATTENTE,
        ]);

        $this->assertDatabaseMissing('member_accounts', ['member_id' => $member->id]);

        $this->ocr->setText("CARTE NATIONALE D'IDENTITE\nNom: BAMBA\nPrenom: PAUL\nN° CI55443322");

        $this->actingAs($gestionnaire, 'web')
            ->post("/members/{$member->id}/documents/verifier", [
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI55443322',
                'recto' => $this->fakeImage('recto.png'),
                'verso' => $this->fakeImage('verso.png'),
            ])
            ->assertRedirect();

        $member->refresh();
        $this->assertSame(MemberIdentityVerificationService::STATUS_CONFIRMEE, $member->verification_documentaire_statut);
        $this->assertDatabaseHas('member_accounts', [
            'member_id' => $member->id,
            'login' => 'paul.import@example.test',
        ]);
        Notification::assertSentTimes(\App\Notifications\TempPasswordNotification::class, 1);
    }

    public function test_modification_champ_sensible_dun_membre_valide_exige_verification_ocr(): void
    {
        $assocId = $this->createAssociation();
        $gestionnaire = $this->createGestionnaire($assocId);
        $statutId = $this->ensureStatutMembreActif();

        $member = Member::create([
            'association_id' => $assocId,
            'nom' => 'Traore',
            'prenom' => 'Ali',
            'email' => 'ali.edit@example.test',
            'telephone' => '+2250700123463',
            'pays_residence' => 'CI',
            'adresse' => 'Abidjan',
            'date_adhesion' => now()->toDateString(),
            'statut' => 'actif',
            'statut_id' => $statutId,
            'type_piece_identite' => 'CNI',
            'numero_piece_identite' => 'CI77889900',
            'verification_documentaire_statut' => MemberIdentityVerificationService::STATUS_CONFIRMEE,
        ]);

        // Modification d'adresse autorisée sans OCR
        $this->actingAs($gestionnaire, 'web')
            ->put("/members/{$member->id}", [
                'nom' => 'Traore',
                'prenom' => 'Ali',
                'email' => 'ali.edit@example.test',
                'telephone' => '+2250700123463',
                'pays_residence' => 'CI',
                'adresse' => 'Nouvelle adresse Plateau',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI77889900',
            ])
            ->assertRedirect(route('members.index'));

        // Modification du numéro de pièce refusée sans nouvelle vérification OCR
        $this->actingAs($gestionnaire, 'web')
            ->put("/members/{$member->id}", [
                'nom' => 'Traore',
                'prenom' => 'Ali',
                'email' => 'ali.edit@example.test',
                'telephone' => '+2250700123463',
                'pays_residence' => 'CI',
                'adresse' => 'Nouvelle adresse Plateau',
                'date_adhesion' => now()->toDateString(),
                'statut_id' => $statutId,
                'type_piece_identite' => 'CNI',
                'numero_piece_identite' => 'CI00000000',
            ])
            ->assertSessionHasErrors('nom');
    }

    public function test_isolation_documents_entre_associations(): void
    {
        $assocA = $this->createAssociation('Assoc A');
        $assocB = $this->createAssociation('Assoc B');
        $gestionnaireB = $this->createGestionnaire($assocB);
        $statutId = $this->ensureStatutMembreActif();

        $memberA = Member::create([
            'association_id' => $assocA,
            'nom' => 'Soro',
            'prenom' => 'Marie',
            'email' => 'marie.a@example.test',
            'telephone' => '+2250700123464',
            'pays_residence' => 'CI',
            'adresse' => 'Abidjan',
            'date_adhesion' => now()->toDateString(),
            'statut' => 'actif',
            'statut_id' => $statutId,
            'verification_documentaire_statut' => MemberIdentityVerificationService::STATUS_CONFIRMEE,
        ]);

        Storage::disk('local')->put("identity-documents/{$assocA}/{$memberA->id}/recto_test.png", 'fake-content');

        $docA = MemberIdentityDocument::create([
            'member_id' => $memberA->id,
            'association_id' => $assocA,
            'code_piece_declare' => 'CNI',
            'numero_piece' => 'CI123456',
            'recto_path' => "identity-documents/{$assocA}/{$memberA->id}/recto_test.png",
            'verification_status' => MemberIdentityVerificationService::STATUS_CONFIRMEE,
        ]);

        // Un gestionnaire de l'association B ne peut pas télécharger le document de A
        $this->actingAs($gestionnaireB, 'web')
            ->get("/members/{$memberA->id}/documents/{$docA->id}/recto")
            ->assertForbidden();

        // Un membre ne peut pas accéder au document d'un autre membre
        $memberB = Member::create([
            'association_id' => $assocB,
            'nom' => 'Nguessan',
            'prenom' => 'Luc',
            'email' => 'luc.b@example.test',
            'telephone' => '+2250700123465',
            'pays_residence' => 'CI',
            'adresse' => 'Bouaké',
            'date_adhesion' => now()->toDateString(),
            'statut' => 'actif',
            'statut_id' => $statutId,
        ]);
        $accountB = MemberAccount::create([
            'member_id' => $memberB->id,
            'login' => 'luc.b@example.test',
            'password' => bcrypt('Secret123!'),
            'actif' => true,
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);
        DB::table('member_account_members')->insert([
            'member_account_id' => $accountB->id,
            'member_id' => $memberB->id,
            'association_id' => $assocB,
            'actif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($accountB, 'member')
            ->get("/membre/profil/documents-identite/{$docA->id}/recto")
            ->assertForbidden();
    }
}
