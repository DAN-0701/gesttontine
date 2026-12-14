<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Planification automatique de la commande cycles:update (Laravel 12)
|--------------------------------------------------------------------------
| Exécution toutes les minutes pour traiter le démarrage automatique,
| l'avancement des tours et la clôture automatique des cycles.
*/
Schedule::command('cycles:update')->everyMinute();

// Vérification quotidienne des abonnements (rappels 30/15/7/1 jours + suspension)
Schedule::command('abonnements:verifier')->dailyAt('08:00');

// Expiration automatique des autorisations d'assistance Super Administrateur
Schedule::command('assistance:expire')->everyMinute();
