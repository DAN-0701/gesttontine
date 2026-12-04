<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsurePaymentSimulationAllowed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class SecurityPhase1Test extends TestCase
{
    public function test_sensitive_web_routes_require_authentication(): void
    {
        $expected = [
            'password.update' => 'auth:web',
            'users.updateall' => 'auth:web',
            'utilisateurs.index' => 'auth:web',
            'utilisateurs.store' => 'auth:web',
            'utilisateurs.assign-role' => 'auth:web',
        ];

        foreach ($expected as $name => $middleware) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, "La route {$name} est introuvable.");
            $this->assertContains(
                $middleware,
                $route->gatherMiddleware(),
                "La route {$name} devrait être protégée par {$middleware}."
            );
        }
    }

    public function test_member_portal_routes_require_member_guard(): void
    {
        $route = Route::getRoutes()->getByName('membre.dashboard');

        $this->assertNotNull($route);
        $this->assertContains('auth:member', $route->gatherMiddleware());
    }

    public function test_management_module_routes_require_web_authentication(): void
    {
        foreach ([
            'membres.index',
            'membres.store',
            'cycles.index',
            'cycles.store',
            'cotisation.index',
            'paiements.manuel',
            'dashboard',
        ] as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, "La route {$name} est introuvable.");
            $this->assertContains(
                'auth:web',
                $route->gatherMiddleware(),
                "La route {$name} devrait être protégée par auth:web."
            );
        }

        $penalites = collect(Route::getRoutes()->getRoutes())->first(
            fn ($route) => $route->uri() === 'penalites' && in_array('POST', $route->methods(), true)
        );

        $this->assertNotNull($penalites, 'La route POST /penalites est introuvable.');
        $this->assertContains('auth:web', $penalites->gatherMiddleware());
    }

    public function test_notifications_accept_users_and_members_but_never_anonymous_visitors(): void
    {
        $route = Route::getRoutes()->getByName('notifications.index');

        $this->assertNotNull($route);
        $this->assertContains('auth:web,member', $route->gatherMiddleware());
    }

    public function test_login_and_password_reset_are_rate_limited(): void
    {
        $login = collect(Route::getRoutes()->getRoutes())->first(
            fn ($route) => $route->uri() === 'login' && in_array('POST', $route->methods(), true)
        );

        $this->assertNotNull($login, 'La route POST /login est introuvable.');
        $this->assertContains('throttle:10,1', $login->gatherMiddleware());
        $this->assertContains('throttle:5,1', Route::getRoutes()->getByName('password.forgot')->gatherMiddleware());
    }

    public function test_payment_simulators_are_attached_to_the_environment_guard(): void
    {
        foreach ([
            'abonnements.simulate',
            'abonnements.simulate.confirm',
            'online-payment.simulate',
            'online-payment.simulate.confirm',
        ] as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, "La route {$name} est introuvable.");
            $this->assertContains(
                'payment.simulation',
                $route->gatherMiddleware(),
                "La route {$name} devrait être protégée par le garde-fou de simulation."
            );
        }
    }

    public function test_simulation_is_disabled_when_not_explicitly_allowed(): void
    {
        config(['services.cinetpay.allow_simulation' => false]);

        $middleware = new EnsurePaymentSimulationAllowed;

        $this->expectException(NotFoundHttpException::class);

        $middleware->handle(
            Request::create('/abonnements/simulate/SUB_TEST', 'GET'),
            fn () => response('ok')
        );
    }

    public function test_simulation_is_allowed_in_local_environment(): void
    {
        config(['services.cinetpay.allow_simulation' => true]);

        $middleware = new EnsurePaymentSimulationAllowed;

        $response = $middleware->handle(
            Request::create('/abonnements/simulate/SUB_TEST', 'GET'),
            fn () => response('ok')
        );

        $this->assertSame(200, $response->getStatusCode());
    }
}
