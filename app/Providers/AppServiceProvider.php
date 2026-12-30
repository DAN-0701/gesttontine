<?php

namespace App\Providers;

use App\Auth\AssociationAwareUserProvider;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Modules\Association\Models\ParametrePlateforme;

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
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // L'authentification ne doit pas être filtrée par l'association
        // courante : un Super Administrateur en mode assistance doit rester
        // connecté alors que son association_id est null.
        Auth::provider('eloquent-association-aware', function ($app, array $config) {
            return new AssociationAwareUserProvider($app['hash'], $config['model']);
        });

        Event::listen(MessageSending::class, function (MessageSending $event) {
            try {
                $html = $event->message->getHtmlBody();
                if (! is_string($html) || ! str_contains($html, 'cid:app-logo')) {
                    return;
                }

                $appLogo = ParametrePlateforme::valeur('app_logo');
                if (! $appLogo) {
                    return;
                }

                $cleanPath = ltrim((string) $appLogo, '/');
                if (Storage::disk('public')->exists($cleanPath)) {
                    $fullPath = Storage::disk('public')->path($cleanPath);
                    if (is_file($fullPath)) {
                        $event->message->embedFromPath($fullPath, 'app-logo');
                    }
                }
            } catch (\Throwable $e) {
            }
        });
    }
}
