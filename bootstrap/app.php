<?php

use App\Http\Middleware\AuditAssistanceActions;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureAssociationContext;
use App\Http\Middleware\EnsureIdentityAuthenticated;
use App\Http\Middleware\EnsureMfaIsVerified;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsurePaymentSimulationAllowed;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            EnsurePasswordIsChanged::class,
            EnsureAccountIsActive::class,
            EnsureMfaIsVerified::class,
        ]);

        $middleware->alias([
            'auth' => Authenticate::class,
            'payment.simulation' => EnsurePaymentSimulationAllowed::class,
            'permission' => EnsurePermission::class,
            'association.context' => EnsureAssociationContext::class,
            'assistance.audit' => AuditAssistanceActions::class,
            'auth.identity' => EnsureIdentityAuthenticated::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
