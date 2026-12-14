<?php

namespace App\Console\Commands;

use App\Support\AssistanceService;
use Illuminate\Console\Command;

class ExpireAssistance extends Command
{
    protected $signature = 'assistance:expire';

    protected $description = "Expire les autorisations d'assistance arrivées à échéance et notifie les parties.";

    public function handle(AssistanceService $assistance): int
    {
        $nombre = $assistance->expirerAutorisationsEchues();

        $this->info("{$nombre} autorisation(s) d'assistance expirée(s).");

        return self::SUCCESS;
    }
}
