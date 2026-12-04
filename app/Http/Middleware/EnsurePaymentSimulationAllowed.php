<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Empêche l'utilisation des pages de simulation de paiement en production.
 *
 * Le simulateur CinetPay permet de valider un paiement sans passer par la
 * passerelle réelle. Il doit donc rester strictement limité aux environnements
 * de développement/test, sauf activation explicite via
 * CINETPAY_ALLOW_SIMULATION=true.
 */
class EnsurePaymentSimulationAllowed
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('services.cinetpay.allow_simulation')) {
            abort(404);
        }

        return $next($request);
    }
}
