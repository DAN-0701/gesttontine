<?php

namespace Modules\Cotisation\Services\Gateways;

use Illuminate\Http\Request;

interface PaymentGatewayInterface
{
    /**
     * Initie une transaction auprès de la passerelle et retourne l'URL de paiement.
     *
     * @param array $payload [transaction_id, amount, currency, description, notify_url, return_url, channels, customer_name, customer_surname, customer_email, customer_phone_number, metadata]
     * @return array [success: bool, payment_url: ?string, payment_token: ?string, message: ?string, raw: array]
     */
    public function initiatePayment(array $payload): array;

    /**
     * Vérifie le statut final d'une transaction auprès de la passerelle.
     *
     * @param string $transactionId
     * @return array [success: bool, status: string ('ACCEPTED'|'REFUSED'|'PENDING'), amount: float, currency: string, message: ?string, raw: array]
     */
    public function verifyPayment(string $transactionId): array;

    /**
     * Vérifie l'authenticité de la signature du webhook entrant.
     */
    public function verifyWebhookSignature(Request $request): bool;
}
