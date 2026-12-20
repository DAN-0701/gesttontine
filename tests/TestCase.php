<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function actingAs(Authenticatable $user, $guard = null)
    {
        parent::actingAs($user, $guard);

        $guardName = $guard ?? config('auth.defaults.guard');
        if (method_exists($user, 'requiresMfa') && $user->requiresMfa()) {
            $this->withSession([
                "mfa.verified.{$guardName}" => (int) $user->getAuthIdentifier(),
            ]);
        }

        return $this;
    }
}
