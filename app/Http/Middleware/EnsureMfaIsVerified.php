<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureMfaIsVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('mfa/*', 'login', 'password/forgot', 'logout')) {
            return $next($request);
        }

        foreach (['web', 'member'] as $guard) {
            $account = Auth::guard($guard)->user();

            if (! $account || ! $account->requiresMfa() || $account->force_password_change) {
                continue;
            }

            if ((int) $request->session()->get("mfa.verified.{$guard}") === (int) $account->getAuthIdentifier()) {
                continue;
            }

            if ($request->wantsJson()) {
                return response()->json([
                    'mfa_required' => true,
                    'redirect' => route('mfa.challenge'),
                ], 403);
            }

            return redirect()->route('mfa.challenge');
        }

        return $next($request);
    }
}
