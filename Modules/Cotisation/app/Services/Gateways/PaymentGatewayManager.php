<?php

namespace Modules\Cotisation\Services\Gateways;

use InvalidArgumentException;

class PaymentGatewayManager
{
    /**
     * Résout une passerelle de paiement par son identifiant.
     * Conçu pour permettre l'ajout futur d'autres passerelles (Wave Direct, PayPal, Stripe, etc.).
     */
    public static function driver(?string $gateway = null): PaymentGatewayInterface
    {
        $resolved = strtolower((string) ($gateway ?: config('services.payment.default_gateway', 'fedapay')));

        return match ($resolved) {
            'fedapay' => new FedaPayGateway(),
            'cinetpay' => new CinetPayGateway(),
            default => throw new InvalidArgumentException("Passerelle de paiement non supportée : {$resolved}"),
        };
    }
}
