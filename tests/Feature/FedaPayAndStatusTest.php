<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Modules\Association\Models\Association;
use Modules\Association\Models\Role;
use Modules\Association\Models\StatutMembre;
use Modules\Cotisation\Services\Gateways\FedaPayGateway;
use Modules\Cotisation\Services\Gateways\PaymentGatewayManager;
use Modules\Members\Models\members as Member;
use Tests\TestCase;

class FedaPayAndStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_fedapay_gateway_initiates_verifies_and_validates_webhook_signature(): void
    {
        config([
            'services.payment.default_gateway' => 'fedapay',
            'services.fedapay.secret_key' => 'sk_sandbox_test_123',
            'services.fedapay.webhook_secret' => 'wh_secret_test',
            'services.fedapay.environment' => 'sandbox',
            'services.fedapay.currency' => 'XOF',
        ]);

        Http::fake([
            'https://sandbox-api.fedapay.com/v1/transactions' => Http::response([
                'v1/transaction' => ['id' => 98765, 'status' => 'pending'],
            ], 200),
            'https://sandbox-api.fedapay.com/v1/transactions/98765/token' => Http::response([
                'url' => 'https://sandbox-process.fedapay.com/token_abc',
                'token' => 'token_abc',
            ], 200),
            'https://sandbox-api.fedapay.com/v1/transactions/98765' => Http::response([
                'v1/transaction' => [
                    'id' => 98765,
                    'status' => 'approved',
                    'amount' => 15000,
                    'currency' => ['iso' => 'XOF'],
                ],
            ], 200),
        ]);

        $gateway = PaymentGatewayManager::driver('fedapay');
        $this->assertInstanceOf(FedaPayGateway::class, $gateway);

        $init = $gateway->initiatePayment([
            'transaction_id' => 'TXN_FP_001',
            'amount' => 15000,
            'currency' => 'XOF',
            'description' => 'Test FedaPay',
            'return_url' => 'http://localhost/return',
            'customer_name' => 'Kouassi',
            'customer_surname' => 'Jean',
            'customer_email' => 'jean@example.test',
            'customer_phone_number' => '+2250700000000',
        ]);

        $this->assertTrue($init['success']);
        $this->assertSame('https://sandbox-process.fedapay.com/token_abc', $init['payment_url']);
        $this->assertSame('98765', $init['payment_token']);

        $check = $gateway->verifyPayment('98765');
        $this->assertTrue($check['success']);
        $this->assertSame('ACCEPTED', $check['status']);
        $this->assertSame(15000.0, $check['amount']);
        $this->assertSame('XOF', $check['currency']);

        // Webhook signature valide / invalide (fail-closed)
        $payload = json_encode(['entity' => ['id' => 98765]]);
        $ts = '1735646400';
        $validSig = hash_hmac('sha256', $ts.'.'.$payload, 'wh_secret_test');

        $goodReq = Request::create('/api/paiement-en-ligne/webhook', 'POST', [], [], [], [
            'HTTP_X_FEDAPAY_SIGNATURE' => "t={$ts},s={$validSig}",
        ], $payload);
        $this->assertTrue($gateway->verifyWebhookSignature($goodReq));

        $badReq = Request::create('/api/paiement-en-ligne/webhook', 'POST', [], [], [], [
            'HTTP_X_FEDAPAY_SIGNATURE' => "t={$ts},s=invalid_sig",
        ], $payload);
        $this->assertFalse($gateway->verifyWebhookSignature($badReq));
    }

    public function test_desactive_requires_end_date_and_suspendu_never_keeps_end_date(): void
    {
        $assoc = Association::create(['nom' => 'Assoc Statut', 'statut' => 'en_activite']);
        $role = Role::withoutGlobalScopes()->whereNull('association_id')->where('nom', 'gestionnaire')->firstOrFail();
        $gest = Users::create([
            'association_id' => $assoc->id,
            'role_id' => $role->id,
            'name' => 'Gest Statut',
            'email' => 'gest.statut@example.test',
            'password' => Hash::make('Secret123!'),
            'role' => 'gestionnaire',
            'mfa_enabled' => false,
        ]);

        $actif = StatutMembre::withoutGlobalScopes()->firstOrCreate(
            ['code_statut' => 'actif', 'association_id' => null],
            ['description_statut' => 'Membre actif', 'actif' => true]
        );
        $desactive = StatutMembre::withoutGlobalScopes()->firstOrCreate(
            ['code_statut' => 'desactive', 'association_id' => null],
            ['description_statut' => 'Membre temporairement désactivé', 'actif' => true]
        );
        $suspendu = StatutMembre::withoutGlobalScopes()->firstOrCreate(
            ['code_statut' => 'suspendu', 'association_id' => null],
            ['description_statut' => 'Membre suspendu', 'actif' => true]
        );

        $member = Member::create([
            'association_id' => $assoc->id,
            'nom' => 'Kone',
            'prenom' => 'Moussa',
            'email' => 'moussa.statut@example.test',
            'telephone' => '+2250700112288',
            'adresse' => 'Abidjan',
            'date_adhesion' => now()->toDateString(),
            'statut' => 'actif',
            'statut_id' => $actif->id,
        ]);

        $this->actingAs($gest, 'web')->withSession(['mfa.verified.web' => $gest->id]);

        // Temporairement désactivé (code 'desactive') sans date de fin => refusé
        $this->post("/members/{$member->id}/statut", [
            'statut_id' => $desactive->id,
        ])->assertSessionHasErrors('desactivation_fin');

        // Temporairement désactivé avec date de fin => accepté
        $end = now()->addDays(7)->format('Y-m-d\TH:i');
        $this->post("/members/{$member->id}/statut", [
            'statut_id' => $desactive->id,
            'desactivation_fin' => $end,
        ])->assertSessionHasNoErrors();
        $this->assertNotNull($member->fresh()->desactivation_fin);

        // Passage en suspendu : exige un motif et efface toute date de fin
        $this->post("/members/{$member->id}/statut", [
            'statut_id' => $suspendu->id,
            'motif_suspension' => 'Décision bureau',
            'desactivation_fin' => $end,
        ])->assertSessionHasNoErrors();
        $fresh = $member->fresh();
        $this->assertSame('Décision bureau', $fresh->motif_suspension);
        $this->assertNull($fresh->desactivation_fin);
    }
}
