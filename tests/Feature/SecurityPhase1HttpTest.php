<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityPhase1HttpTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_login_page_still_loads(): void
    {
        $this->get('/login')->assertOk();
    }

    public function test_utilisateurs_page_redirects_anonymous_visitors_to_login(): void
    {
        $this->get('/utilisateurs')->assertRedirect('/login');
    }

    public function test_utilisateurs_creation_is_rejected_for_anonymous_visitors(): void
    {
        $this->postJson('/utilisateurs', [
            'name' => 'Intrus',
            'email' => 'intrus@example.com',
            'password' => 'MotDePasse123!',
        ])->assertUnauthorized();
    }

    public function test_password_update_is_rejected_for_anonymous_visitors(): void
    {
        $this->postJson('/update', [
            'email' => 'victime@example.com',
            'password' => 'NouveauMotDePasse123!',
        ])->assertUnauthorized();
    }

    public function test_member_portal_redirects_anonymous_visitors_to_login(): void
    {
        $this->get('/membre/dashboard')->assertRedirect('/login');
    }

    public function test_management_pages_redirect_anonymous_visitors_to_login(): void
    {
        foreach (['/membres', '/cycles', '/cotisations', '/tours', '/notifications'] as $uri) {
            $this->get($uri)->assertRedirect('/login');
        }
    }

    public function test_management_actions_reject_anonymous_visitors(): void
    {
        $this->post('/penalites', [])->assertRedirect('/login');
        $this->post('/paiements', [])->assertRedirect('/login');
        $this->post('/membres', [])->assertRedirect('/login');
    }

    public function test_subscription_simulator_is_not_reachable_when_disabled(): void
    {
        config(['services.cinetpay.allow_simulation' => false]);

        $this->get('/abonnements/simulate/SUB_TEST')->assertNotFound();
    }

    public function test_payment_simulator_requires_a_member_session(): void
    {
        config(['services.cinetpay.allow_simulation' => false]);

        // Un visiteur anonyme est renvoyé vers la connexion avant tout accès
        // au simulateur (le middleware d'authentification est prioritaire).
        $this->get('/paiement-en-ligne/simulate/TXN_TEST')->assertRedirect('/login');
    }
}
