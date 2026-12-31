<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Modules\Abonnement\Models\Abonnement;
use Modules\Association\Models\Association;
use Modules\Association\Models\MoyenPaiement;

class PublicController extends Controller
{
    /**
     * Page d'accueil publique / Landing page
     */
    public function index()
    {
        $stats = [
            'associations_count' => Association::where('statut', 'en_activite')->count(),
            'platform_version' => '2.0',
        ];

        $abonnements = Abonnement::where('statut', 'actif')
            ->orderBy('montant', 'asc')
            ->get();

        return Inertia::render('Landing/Index', [
            'stats' => $stats,
            'abonnements' => $abonnements,
            'moyensPaiement' => MoyenPaiement::pourAbonnement(),
        ]);
    }
}
