<?php

namespace Modules\Cotisation\Services\Gateways;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CinetPayGateway implements PaymentGatewayInterface
{
    protected ?string $apiKey;

    protected ?string $siteId;

    protected ?string $secretKey;

    protected string $baseUrl;

    protected string $defaultCurrency;

    public function __construct()
    {
        $this->apiKey = config('services.cinetpay.apikey');
        $this->siteId = config('services.cinetpay.site_id');
        $this->secretKey = config('services.cinetpay.secret_key');
        $this->baseUrl = rtrim(config('services.cinetpay.base_url', 'https://api-checkout.cinetpay.com/v2'), '/');
        $this->defaultCurrency = config('services.cinetpay.currency', 'XOF');
    }

    public function isConfigured(): bool
    {
        return ! empty($this->apiKey) && ! empty($this->siteId);
    }

    /**
     * Créer une transaction CinetPay v2 (POST /v2/payment)
     */
    public function initiatePayment(array $payload): array
    {
        $amount = (int) round($payload['amount']);
        $currency = $payload['currency'] ?? $this->defaultCurrency;
        $transactionId = $payload['transaction_id'];

        // Mode simulation locale si les clés CinetPay ne sont pas encore configurées dans .env
        if (! $this->isConfigured()) {
            // En production, une passerelle non configurée doit échouer explicitement
            // plutôt que de générer un faux paiement.
            if (! config('services.cinetpay.allow_simulation')) {
                Log::error('CinetPay non configuré et simulation désactivée.');

                return [
                    'success' => false,
                    'simulated' => false,
                    'payment_url' => null,
                    'payment_token' => null,
                    'message' => 'La passerelle de paiement n\'est pas configurée.',
                    'raw' => ['mode' => 'unconfigured'],
                ];
            }

            return [
                'success' => true,
                'simulated' => true,
                'payment_url' => url("/paiement-en-ligne/simulate/{$transactionId}"),
                'payment_token' => 'SIM_'.$transactionId,
                'message' => 'Mode sandbox local (clés CinetPay non configurées dans .env).',
                'raw' => ['mode' => 'simulated'],
            ];
        }

        $body = [
            'apikey' => $this->apiKey,
            'site_id' => $this->siteId,
            'transaction_id' => $transactionId,
            'amount' => $amount,
            'currency' => $currency,
            'description' => $payload['description'] ?? 'Paiement cotisation tontine',
            'notify_url' => $payload['notify_url'],
            'return_url' => $payload['return_url'],
            'channels' => $payload['channels'] ?? 'ALL',
            'lang' => 'fr',
            'metadata' => is_array($payload['metadata'] ?? null) ? json_encode($payload['metadata']) : ($payload['metadata'] ?? ''),
            'customer_id' => (string) ($payload['customer_id'] ?? ''),
            'customer_name' => $payload['customer_name'] ?? 'Membre',
            'customer_surname' => $payload['customer_surname'] ?? 'Tontine',
            'customer_email' => $payload['customer_email'] ?? 'membre@tontine.local',
            'customer_phone_number' => $payload['customer_phone_number'] ?? '0000000000',
            'customer_address' => $payload['customer_address'] ?? 'Abidjan',
            'customer_city' => $payload['customer_city'] ?? 'Abidjan',
            'customer_country' => $payload['customer_country'] ?? 'CI',
            'customer_state' => $payload['customer_state'] ?? 'CI',
            'customer_zip_code' => $payload['customer_zip_code'] ?? '00225',
        ];

        try {
            $response = Http::timeout(20)
                ->acceptJson()
                ->post("{$this->baseUrl}/payment", $body);

            $data = $response->json() ?? [];

            if ($response->successful() && ($data['code'] ?? null) === '201' && ! empty($data['data']['payment_url'])) {
                return [
                    'success' => true,
                    'simulated' => false,
                    'payment_url' => $data['data']['payment_url'],
                    'payment_token' => $data['data']['payment_token'] ?? null,
                    'message' => $data['message'] ?? 'Transaction créée',
                    'raw' => $data,
                ];
            }

            Log::warning('CinetPay initiatePayment error', ['status' => $response->status(), 'body' => $data]);

            return [
                'success' => false,
                'simulated' => false,
                'payment_url' => null,
                'payment_token' => null,
                'message' => $data['description'] ?? $data['message'] ?? 'Erreur lors de l\'initialisation CinetPay.',
                'raw' => $data,
            ];
        } catch (\Throwable $e) {
            Log::error('CinetPay initiatePayment exception', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'simulated' => false,
                'payment_url' => null,
                'payment_token' => null,
                'message' => 'Impossible de joindre CinetPay : '.$e->getMessage(),
                'raw' => [],
            ];
        }
    }

    /**
     * Vérifier le statut final d'une transaction (POST /v2/payment/check)
     */
    public function verifyPayment(string $transactionId): array
    {
        if (! $this->isConfigured()) {
            if (! config('services.cinetpay.allow_simulation')) {
                Log::error('CinetPay non configuré : vérification de paiement refusée.');

                return [
                    'success' => false,
                    'status' => 'REFUSED',
                    'amount' => 0,
                    'currency' => $this->defaultCurrency,
                    'message' => 'La passerelle de paiement n\'est pas configurée.',
                    'raw' => ['mode' => 'unconfigured'],
                ];
            }

            return [
                'success' => true,
                'status' => 'PENDING',
                'amount' => 0,
                'currency' => $this->defaultCurrency,
                'message' => 'Mode sandbox local',
                'raw' => ['mode' => 'simulated'],
            ];
        }

        try {
            $response = Http::timeout(20)
                ->acceptJson()
                ->post("{$this->baseUrl}/payment/check", [
                    'apikey' => $this->apiKey,
                    'site_id' => $this->siteId,
                    'transaction_id' => $transactionId,
                ]);

            $data = $response->json() ?? [];
            $status = strtoupper($data['data']['status'] ?? 'PENDING');

            if (! in_array($status, ['ACCEPTED', 'REFUSED', 'PENDING'])) {
                $status = ($data['code'] ?? '') === '00' ? 'ACCEPTED' : 'PENDING';
            }

            return [
                'success' => $response->successful(),
                'status' => $status,
                'amount' => (float) ($data['data']['amount'] ?? 0),
                'currency' => $data['data']['currency'] ?? $this->defaultCurrency,
                'message' => $data['message'] ?? null,
                'raw' => $data,
            ];
        } catch (\Throwable $e) {
            Log::error('CinetPay verifyPayment exception', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'status' => 'PENDING',
                'amount' => 0,
                'currency' => $this->defaultCurrency,
                'message' => $e->getMessage(),
                'raw' => [],
            ];
        }
    }

    /**
     * Vérifier le header x-token envoyé par le webhook CinetPay via HMAC-SHA256
     */
    public function verifyWebhookSignature(Request $request): bool
    {
        if (! $this->isConfigured() || empty($this->secretKey)) {
            Log::warning('CinetPay webhook refusé : passerelle non configurée ou clé secrète absente.');

            return false;
        }

        $xToken = $request->header('x-token');
        if (empty($xToken)) {
            Log::warning('CinetPay webhook refusé : en-tête x-token manquant.');

            return false;
        }

        $dataString = ($request->input('cpm_site_id') ?? '')
            .($request->input('cpm_trans_id') ?? '')
            .($request->input('cpm_trans_date') ?? '')
            .($request->input('cpm_amount') ?? '')
            .($request->input('cpm_currency') ?? '')
            .($request->input('signature') ?? '')
            .($request->input('payment_method') ?? '')
            .($request->input('cel_phone_num') ?? '')
            .($request->input('cpm_phone_prefixe') ?? '')
            .($request->input('cpm_language') ?? '')
            .($request->input('cpm_version') ?? '')
            .($request->input('cpm_payment_config') ?? '')
            .($request->input('cpm_page_action') ?? '')
            .($request->input('cpm_custom') ?? '')
            .($request->input('cpm_designation') ?? '')
            .($request->input('cpm_error_message') ?? '');

        $expectedToken = hash_hmac('sha256', $dataString, $this->secretKey);

        return hash_equals($expectedToken, $xToken);
    }
}
