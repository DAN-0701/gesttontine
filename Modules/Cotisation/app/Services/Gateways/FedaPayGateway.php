<?php

namespace Modules\Cotisation\Services\Gateways;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FedaPayGateway implements PaymentGatewayInterface
{
    protected ?string $secretKey;

    protected ?string $publicKey;

    protected ?string $webhookSecret;

    protected string $environment;

    protected string $baseUrl;

    protected string $defaultCurrency;

    public function __construct()
    {
        $this->secretKey = config('services.fedapay.secret_key');
        $this->publicKey = config('services.fedapay.public_key');
        $this->webhookSecret = config('services.fedapay.webhook_secret');
        $this->environment = strtolower((string) config('services.fedapay.environment', 'sandbox'));
        $defaultUrl = $this->environment === 'live'
            ? 'https://api.fedapay.com/v1'
            : 'https://sandbox-api.fedapay.com/v1';
        $this->baseUrl = rtrim((string) (config('services.fedapay.base_url') ?: $defaultUrl), '/');
        $this->defaultCurrency = strtoupper((string) config('services.fedapay.currency', 'XOF'));
    }

    public function isConfigured(): bool
    {
        return ! empty($this->secretKey);
    }

    /**
     * Initie une transaction FedaPay v1 et retourne l'URL de paiement Checkout.
     */
    public function initiatePayment(array $payload): array
    {
        $amount = (int) round((float) $payload['amount']);
        $currency = strtoupper((string) ($payload['currency'] ?? $this->defaultCurrency));
        $transactionId = (string) $payload['transaction_id'];

        if (! $this->isConfigured()) {
            if (! config('services.fedapay.allow_simulation')) {
                Log::error('FedaPay non configuré et simulation désactivée.');

                return [
                    'success' => false,
                    'simulated' => false,
                    'payment_url' => null,
                    'payment_token' => null,
                    'message' => 'La passerelle FedaPay n’est pas configurée.',
                    'raw' => ['mode' => 'unconfigured'],
                ];
            }

            return [
                'success' => true,
                'simulated' => true,
                'payment_url' => url("/paiement-en-ligne/simulate/{$transactionId}"),
                'payment_token' => 'SIM_FP_'.$transactionId,
                'message' => 'Mode sandbox local (clé FedaPay absente dans .env).',
                'raw' => ['mode' => 'simulated'],
            ];
        }

        $body = [
            'description' => $payload['description'] ?? 'Paiement GestTontine',
            'amount' => $amount,
            'currency' => ['iso' => $currency],
            'callback_url' => $payload['return_url'],
            'custom_metadata' => array_merge(
                is_array($payload['metadata'] ?? null) ? $payload['metadata'] : [],
                ['merchant_reference' => $transactionId]
            ),
            'customer' => array_filter([
                'firstname' => $payload['customer_surname'] ?? 'Membre',
                'lastname' => $payload['customer_name'] ?? 'GestTontine',
                'email' => $payload['customer_email'] ?? 'membre@tontine.local',
                'phone_number' => ! empty($payload['customer_phone_number'])
                    ? [
                        'number' => (string) $payload['customer_phone_number'],
                        'country' => strtolower((string) ($payload['customer_country'] ?? 'ci')),
                    ]
                    : null,
            ]),
        ];

        try {
            $response = Http::withToken($this->secretKey)
                ->timeout(20)
                ->acceptJson()
                ->post("{$this->baseUrl}/transactions", $body);

            $data = $response->json() ?? [];
            $tx = $data['v1/transaction'] ?? $data['transaction'] ?? $data;
            $remoteId = $tx['id'] ?? null;

            if (! $response->successful() || ! $remoteId) {
                Log::warning('FedaPay initiatePayment error', ['status' => $response->status(), 'body' => $data]);

                return [
                    'success' => false,
                    'simulated' => false,
                    'payment_url' => null,
                    'payment_token' => null,
                    'message' => $data['message'] ?? 'Erreur lors de la création de la transaction FedaPay.',
                    'raw' => $data,
                ];
            }

            // Générer le lien de paiement Checkout FedaPay
            $tokenResponse = Http::withToken($this->secretKey)
                ->timeout(20)
                ->acceptJson()
                ->post("{$this->baseUrl}/transactions/{$remoteId}/token");

            $tokenData = $tokenResponse->json() ?? [];
            $paymentUrl = $tokenData['url'] ?? ($tx['payment_url'] ?? null);
            $paymentToken = $tokenData['token'] ?? (string) $remoteId;

            if (! $tokenResponse->successful() || empty($paymentUrl)) {
                Log::warning('FedaPay token error', ['status' => $tokenResponse->status(), 'body' => $tokenData]);

                return [
                    'success' => false,
                    'simulated' => false,
                    'payment_url' => null,
                    'payment_token' => null,
                    'message' => $tokenData['message'] ?? 'Impossible de générer le lien de paiement FedaPay.',
                    'raw' => $tokenData,
                ];
            }

            return [
                'success' => true,
                'simulated' => false,
                'payment_url' => $paymentUrl,
                'payment_token' => (string) $remoteId,
                'message' => 'Transaction FedaPay créée.',
                'raw' => [
                    'transaction' => $tx,
                    'token' => $paymentToken,
                ],
            ];
        } catch (\Throwable $e) {
            Log::error('FedaPay initiatePayment exception', ['error' => $e->getMessage()]);

            return [
                'success' => false,
                'simulated' => false,
                'payment_url' => null,
                'payment_token' => null,
                'message' => 'Impossible de joindre FedaPay : '.$e->getMessage(),
                'raw' => [],
            ];
        }
    }

    /**
     * Vérifie le statut d'une transaction FedaPay auprès de l'API.
     */
    public function verifyPayment(string $transactionId): array
    {
        if (! $this->isConfigured()) {
            if (! config('services.fedapay.allow_simulation')) {
                return [
                    'success' => false,
                    'status' => 'REFUSED',
                    'amount' => 0,
                    'currency' => $this->defaultCurrency,
                    'message' => 'La passerelle FedaPay n’est pas configurée.',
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
            $response = Http::withToken($this->secretKey)
                ->timeout(20)
                ->acceptJson()
                ->get("{$this->baseUrl}/transactions/{$transactionId}");

            $data = $response->json() ?? [];
            $tx = $data['v1/transaction'] ?? $data['transaction'] ?? $data;
            $rawStatus = strtolower((string) ($tx['status'] ?? 'pending'));

            $status = match ($rawStatus) {
                'approved', 'transferred' => 'ACCEPTED',
                'declined', 'canceled', 'cancelled', 'expired', 'refunded' => 'REFUSED',
                default => 'PENDING',
            };

            $currency = strtoupper((string) ($tx['currency']['iso'] ?? $this->defaultCurrency));

            return [
                'success' => $response->successful(),
                'status' => $status,
                'amount' => (float) ($tx['amount'] ?? 0),
                'currency' => $currency,
                'message' => $tx['status'] ?? null,
                'raw' => $data,
            ];
        } catch (\Throwable $e) {
            Log::error('FedaPay verifyPayment exception', ['error' => $e->getMessage()]);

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
     * Vérifie la signature HMAC-SHA256 du webhook FedaPay (en-tête X-FEDAPAY-SIGNATURE).
     * Fail-closed : refuse systématiquement si le secret ou l'en-tête est absent.
     */
    public function verifyWebhookSignature(Request $request): bool
    {
        if (! $this->isConfigured() || empty($this->webhookSecret)) {
            Log::warning('FedaPay webhook refusé : passerelle non configurée ou secret webhook absent.');

            return false;
        }

        $header = (string) $request->header('X-FEDAPAY-SIGNATURE', '');
        if ($header === '') {
            Log::warning('FedaPay webhook refusé : en-tête X-FEDAPAY-SIGNATURE manquant.');

            return false;
        }

        // Format standard FedaPay : t=timestamp,s=signature
        $timestamp = null;
        $signature = null;
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, null);
            if ($k === 't') {
                $timestamp = $v;
            } elseif ($k === 's') {
                $signature = $v;
            }
        }

        if (! $timestamp || ! $signature) {
            Log::warning('FedaPay webhook refusé : format de signature invalide.');

            return false;
        }

        $signedPayload = $timestamp.'.'.$request->getContent();
        $expected = hash_hmac('sha256', $signedPayload, $this->webhookSecret);

        return hash_equals($expected, $signature);
    }
}
