<?php

namespace App\Providers;

use App\Auth\AssociationAwareUserProvider;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // L'authentification ne doit pas être filtrée par l'association
        // courante : un Super Administrateur en mode assistance doit rester
        // connecté alors que son association_id est null.
        Auth::provider('eloquent-association-aware', function ($app, array $config) {
            return new AssociationAwareUserProvider($app['hash'], $config['model']);
        });
    }
}
