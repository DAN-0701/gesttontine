<?php

namespace Tests\Feature;

use App\Models\Users;
use App\Services\ActiveMemberResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Abonnement\Models\Abonnement;
use Modules\Abonnement\Models\SouscriptionAbonnement;
use Modules\Association\Models\Association;
use Modules\Association\Models\Devise;
use Modules\Association\Models\MemberAccount;
use Modules\Association\Models\MoyenPaiement;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cotisation\Models\Paiements;
use Modules\Cotisation\Models\TransactionEnLigne;
use Modules\Cotisation\Services\Gateways\CinetPayGateway;
use Modules\Cycle\Models\Cycle;
use Modules\Cycle\Models\Tours;
use Modules\Members\Models\members as Member;
use Tests\TestCase;

class CriticalSecurityFixesTest extends TestCase
{
    use RefreshDatabase;

    private function association(string $nom = 'Assoc Sec'): int
    {
        return (int) DB::table('associations')->insertGetId([
            'nom' => $nom,
            'statut' => 'en_activite',
        ]);
    }

    public function test_1_routes_api_cycle_refusent_les_acces_anonymes(): void
    {
        $this->getJson('/api/cycles')->assertStatus(401);
        $this->postJson('/api/cycles', ['libelle' => 'Pirate'])->assertStatus(401);
        $this->getJson('/api/tours')->assertStatus(401);
        $this->postJson('/api/tours/1/distribuer')->assertStatus(401);
        $this->postJson('/api/cycles/1/demarrer')->assertStatus(401);
        $this->postJson('/api/cycles/1/cloturer')->assertStatus(401);
        $this->putJson('/api/cycles/1/rangs', [])->assertStatus(401);
    }

    public function test_2_etapes_creation_association_protegees_par_session(): void
    {
        $assocId = $this->association('Assoc Non Autorisée');

        // Accès direct sans session d'inscription => 403
        $this->get("/creer-association/{$assocId}/administrateur")->assertForbidden();
        $this->post("/creer-association/{$assocId}/administrateur", [
            'name' => 'Pirate',
            'email' => 'pirate.assoc@example.test',
        ])->assertForbidden();
        $this->get("/creer-association/{$assocId}/charte")->assertForbidden();
        $this->post("/creer-association/{$assocId}/charte", ['contenu' => 'Faux'])->assertForbidden();

        // Session expirée => 403
        $this->withSession([
            'association_registration_id' => $assocId,
            'association_registration_expires_at' => now()->subMinute()->timestamp,
        ])->get("/creer-association/{$assocId}/administrateur")->assertForbidden();

        // Session d'une autre association => 403
        $otherAssocId = $this->association('Autre Assoc');
        $this->withSession([
            'association_registration_id' => $otherAssocId,
            'association_registration_expires_at' => now()->addHour()->timestamp,
        ])->get("/creer-association/{$assocId}/administrateur")->assertForbidden();

        // Session valide => autorisée
        $this->withSession([
            'association_registration_id' => $assocId,
            'association_registration_expires_at' => now()->addHour()->timestamp,
        ])->get("/creer-association/{$assocId}/administrateur")->assertOk();

        // Une fois un gestionnaire créé, impossible de recréer un second gestionnaire via l'étape 2
        Users::create([
            'association_id' => $assocId,
            'name' => 'Gestionnaire Existant',
            'email' => 'gest.existant@example.test',
            'password' => bcrypt('Secret123!'),
            'role' => 'gestionnaire',
        ]);
        $this->withSession([
            'association_registration_id' => $assocId,
            'association_registration_expires_at' => now()->addHour()->timestamp,
        ])->post("/creer-association/{$assocId}/administrateur", [
            'name' => 'Second Piraté',
            'email' => 'second.pirate@example.test',
        ])->assertForbidden();
    }

    public function test_3_route_membre_payer_nest_plus_accessible(): void
    {
        $assocId = $this->association();
        $member = Member::create([
            'association_id' => $assocId,
            'nom' => 'Test',
            'prenom' => 'Membre',
            'email' => 'membre.payer@example.test',
            'telephone' => '+2250700112200',
            'adresse' => 'Abidjan',
            'date_adhesion' => now()->toDateString(),
            'statut' => 'actif',
        ]);
        $account = MemberAccount::create([
            'member_id' => $member->id,
            'login' => $member->email,
            'password' => bcrypt('Secret123!'),
            'actif' => true,
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);

        // Anonyme et authentifié : la route dangereuse est supprimée (404 / 405).
        $this->postJson('/membre/payer', ['cycle_id' => 1, 'mode_paiement' => 'tout_cycle'])->assertNotFound();
        $this->actingAs($account, 'member')
            ->postJson('/membre/payer', ['cycle_id' => 1, 'mode_paiement' => 'tout_cycle'])
            ->assertNotFound();
    }

    public function test_4_webhook_cinetpay_refuse_sans_cle_secrete_ou_signature_invalide(): void
    {
        config()->set('services.cinetpay.apikey', null);
        config()->set('services.cinetpay.site_id', null);
        config()->set('services.cinetpay.secret_key', null);

        $gateway = new CinetPayGateway;
        $req = Request::create('/api/paiement-en-ligne/webhook', 'POST', ['cpm_trans_id' => 'TXN_TEST']);
        $this->assertFalse($gateway->verifyWebhookSignature($req));

        config()->set('services.cinetpay.apikey', 'api_key');
        config()->set('services.cinetpay.site_id', 'site_id');
        config()->set('services.cinetpay.secret_key', '');
        $gateway2 = new CinetPayGateway;
        $this->assertFalse($gateway2->verifyWebhookSignature($req));

        config()->set('services.cinetpay.secret_key', 'my_secret');
        $gateway3 = new CinetPayGateway;
        $this->assertFalse($gateway3->verifyWebhookSignature($req));

        $reqBad = Request::create('/api/paiement-en-ligne/webhook', 'POST', ['cpm_trans_id' => 'TXN_TEST']);
        $reqBad->headers->set('x-token', 'bad_hmac');
        $this->assertFalse($gateway3->verifyWebhookSignature($reqBad));
    }

    public function test_5_verification_montant_et_devise_bloque_webhook_incoherent(): void
    {
        config()->set('services.cinetpay.apikey', 'api_key');
        config()->set('services.cinetpay.site_id', 'site_id');
        config()->set('services.cinetpay.secret_key', 'my_secret');
        config()->set('services.cinetpay.currency', 'XOF');

        $abonnement = Abonnement::create([
            'nom' => 'Pack Sec',
            'montant' => 10000,
            'duree_mois' => 1,
            'frais_gestion_cycle' => 0,
            'statut' => 'actif',
        ]);
        $sub = SouscriptionAbonnement::create([
            'abonnement_id' => $abonnement->id,
            'nom' => 'Test',
            'prenom' => 'User',
            'email' => 'sub.sec@example.test',
            'telephone' => '+2250700112211',
            'montant_paye' => 0,
            'reference_paiement' => 'SUB_SEC_001',
            'statut' => 'en_attente',
            'date_souscription' => now(),
        ]);

        // Montant confirmé inférieur au montant attendu (5000 < 10000) => refusé
        Http::fake([
            'https://api-checkout.cinetpay.com/v2/payment/check' => Http::response([
                'code' => '00',
                'data' => ['status' => 'ACCEPTED', 'amount' => 5000, 'currency' => 'XOF'],
            ], 200),
        ]);

        $dataString = 'SUB_SEC_001';
        $sig = hash_hmac('sha256', $dataString, 'my_secret');

        $this->postJson('/api/abonnements/webhook', ['cpm_trans_id' => 'SUB_SEC_001'], ['x-token' => $sig])
            ->assertStatus(422);
        $this->assertSame('en_attente', $sub->fresh()->statut);
    }

    public function test_6_belongs_to_association_resout_lassociation_active_multi_associations(): void
    {
        $assocA = $this->association('Assoc A');
        $assocB = $this->association('Assoc B');

        $memberA = Member::create([
            'association_id' => $assocA,
            'nom' => 'Multi',
            'prenom' => 'MembreA',
            'email' => 'multi.scope@example.test',
            'telephone' => '+2250700112221',
            'adresse' => 'Abidjan',
            'date_adhesion' => now()->toDateString(),
            'statut' => 'actif',
        ]);
        $memberB = Member::create([
            'association_id' => $assocB,
            'nom' => 'Multi',
            'prenom' => 'MembreB',
            'email' => 'multi.scope@example.test',
            'telephone' => '+2250700112221',
            'adresse' => 'Bouaké',
            'date_adhesion' => now()->toDateString(),
            'statut' => 'actif',
        ]);

        $account = MemberAccount::create([
            'member_id' => $memberA->id,
            'login' => 'multi.scope@example.test',
            'password' => bcrypt('Secret123!'),
            'actif' => true,
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);

        DB::table('member_account_members')->insert([
            [
                'member_account_id' => $account->id,
                'member_id' => $memberA->id,
                'association_id' => $assocA,
                'actif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'member_account_id' => $account->id,
                'member_id' => $memberB->id,
                'association_id' => $assocB,
                'actif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->actingAs($account, 'member');

        // Note: dans PHPUnit, app()->runningInConsole() est true, donc le global scope
        // est ignoré en CLI ; on vérifie directement le résolveur utilisé par
        // BelongsToAssociation::resolveMemberAssociationId().
        $resolveMethod = new \ReflectionMethod(Member::class, 'resolveMemberAssociationId');
        $resolveMethod->setAccessible(true);

        $session = $this->app['session']->driver();
        $session->put(ActiveMemberResolver::SESSION_KEY, $assocB);
        request()->setLaravelSession($session);
        $this->assertSame($assocB, $resolveMethod->invoke(null, $account));

        // Bascule vers A => résout immédiatement A sans cache statique figé sur B
        $session->put(ActiveMemberResolver::SESSION_KEY, $assocA);
        $this->assertSame($assocA, $resolveMethod->invoke(null, $account));

        // Sans sélection explicite sur un compte multi-associations => null (aucun repli silencieux vers member_accounts.member_id)
        $session->forget(ActiveMemberResolver::SESSION_KEY);
        $this->assertNull($resolveMethod->invoke(null, $account));
    }
}
