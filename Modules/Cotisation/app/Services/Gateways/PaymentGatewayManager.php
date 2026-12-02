<?php

namespace Modules\Cotisation\Services\Gateways;

use InvalidArgumentException;

class PaymentGatewayManager
{
    /**
     * Résout une passerelle de paiement par son identifiant.
     * Conçu pour permettre l'ajout futur d'autres passerelles (Wave Direct, PayPal, Stripe, etc.).
     */
    public static function driver(string $gateway = 'cinetpay'): PaymentGatewayInterface
    {
        return match (strtolower($gateway)) {
            'cinetpay' => new CinetPayGateway(),
            default    => throw new InvalidArgumentException("Passerelle de paiement non supportée : {$gateway}"),
        };
    }
}
