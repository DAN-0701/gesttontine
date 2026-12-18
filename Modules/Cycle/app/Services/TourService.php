<?php

namespace Modules\Cycle\Services;

use App\Models\Users;
use Carbon\Carbon;
use Modules\Administration\Models\Notification;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\Caution;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cotisation\Services\CautionService;
use Modules\Cotisation\Services\PenaliteService;
use Modules\Cycle\Models\Cycle;
use Modules\Cycle\Models\CycleMembers;
use Modules\Cycle\Models\Tours;

class TourService
{
    /**
     * Calcule la date de fin d'un tour : Périodicité + Délai de tolérance
     */
    public function calculerDateFinTour(Carbon $dateDebut, string $periodicite, int $delaiToleranceJours = 0, ?int $dureeMois = null, ?int $dureeJours = null): Carbon
    {
        $finBase = $dateDebut->copy();

        // Priorité aux durées définies par l'association (périodicités
        // personnalisées) ; repli sur les codes standards historiques.
        if (($dureeMois ?? 0) > 0) {
            $finBase->addMonths((int) $dureeMois);
        } elseif (($dureeJours ?? 0) > 0) {
            $finBase->addDays((int) $dureeJours);
        } else {
            $per = strtolower(trim($periodicite));

            $finBase = match ($per) {
                'journalier', 'quotidien' => $dateDebut->copy()->addDay(),
                'hebdomadaire' => $dateDebut->copy()->addWeek(),
                'trimestrielle', 'trimestriel' => $dateDebut->copy()->addMonths(3),
                'semestrielle', 'semestriel' => $dateDebut->copy()->addMonths(6),
                'annuelle', 'annuel' => $dateDebut->copy()->addYear(),
                default => $dateDebut->copy()->addMonth(), // mensuelle
            };
        }

        return $finBase->addDays(max(0, $delaiToleranceJours));
    }

    /**
     * Calcule la date de fin totale du cycle en enchaînant tous les tours
     */
    public function calculerDateFinCycle(Carbon $dateDebut, string $periodicite, int $nbMembres, int $delaiToleranceJours = 0, ?int $dureeMois = null, ?int $dureeJours = null): Carbon
    {
        $courant = $dateDebut->copy();
        $count = max(1, $nbMembres);
        for ($i = 0; $i < $count; $i++) {
            $courant = $this->calculerDateFinTour($courant, $periodicite, $delaiToleranceJours, $dureeMois, $dureeJours);
        }

        return $courant;
    }

    /**
     * Génère automatiquement les tours et cotisations pour un cycle
     */
    public function genererTours(Cycle $cycle): void
    {
        $participants = CycleMembers::where('cycle_id', $cycle->id)
            ->orderBy('rang')
            ->get();

        if ($participants->count() === 0) {
            return;
        }

        $courantDebut = Carbon::parse($cycle->date_debut);
        $tolerance = (int) ($cycle->delai_tolerance_jours ?? 0);
        $today = Carbon::today();

        $periode = $cycle->periodiciteDetails;
        $dureeMois = $periode?->duree_mois;
        $dureeJours = $periode?->duree_jours;

        foreach ($participants as $index => $participant) {
            $numero = $index + 1;

            // Chaque tour commence à la fin du précédent ; durée réelle = Périodicité + Tolérance
            $dateOuverture = $courantDebut->copy();
            $dateEcheance = $this->calculerDateFinTour($dateOuverture, $cycle->periodicite, $tolerance, $dureeMois, $dureeJours);
            $courantDebut = $dateEcheance->copy();

            // Dès que les tours sont générés au démarrage d'un cycle, le Tour 1 doit être 'ouvert'
            // pour permettre immédiatement les paiements, la gestion du bénéficiaire et la clôture.
            $statut = ($numero === 1) ? 'ouvert' : 'brouillon';

            $tour = Tours::create([
                'association_id' => $cycle->association_id,
                'cycle_id' => $cycle->id,
                'beneficiaire_id' => $participant->member_id,
                'numero' => $numero,
                'date_ouverture' => $dateOuverture->toDateString(),
                'date_echeance' => $dateEcheance->toDateString(),
                'date_prevue' => $dateEcheance->toDateString(),
                'montant_distribue' => 0,
                'statut' => $statut,
            ]);

            // Génération des cotisations attendues
            foreach ($participants as $cotisant) {
                Cotisation::create([
                    'association_id' => $cycle->association_id,
                    'tour_id' => $tour->id,
                    'membre_id' => $cotisant->member_id,
                    'montant_attendu' => $cycle->montant_cotisation,
                    'montant_paye' => 0,
                    'statut' => 'en_attente',
                ]);
            }
        }

        // Synchroniser la date_fin du cycle avec la date de fin du dernier tour
        $cycle->update(['date_fin' => $courantDebut->toDateString()]);
    }

    /**
     * Traite les dates d'ouverture et d'échéance de manière automatique
     */
    public function traiterToursAutomatique(): void
    {
        $today = Carbon::today()->toDateString();

        // 1. Ouvrir les tours dont date_ouverture <= aujourd'hui et qui sont encore en brouillon/en_attente
        $toursAOuvrir = Tours::whereIn('statut', ['brouillon', 'en_attente'])
            ->whereNotNull('date_ouverture')
            ->where('date_ouverture', '<=', $today)
            ->whereHas('cycle', fn ($q) => $q->where('statut', 'actif'))
            ->get();

        foreach ($toursAOuvrir as $t) {
            // Un seul tour ouvert par cycle
            $dejaOuvert = Tours::where('cycle_id', $t->cycle_id)->where('statut', 'ouvert')->exists();
            if (! $dejaOuvert) {
                $t->update(['statut' => 'ouvert']);
            }
        }

        // 2. Vérifier les échéances (date_echeance inclut déjà périodicité + délai de tolérance)
        $toursOuverts = Tours::where('statut', 'ouvert')
            ->with(['cycle.devise', 'cycle.association', 'cotisations.membre'])
            ->get();

        foreach ($toursOuverts as $tour) {
            $cycle = $tour->cycle;
            if (! $cycle) {
                continue;
            }

            $deviseSymbole = $cycle->devise_symbole
                ?: ($cycle->devise?->symbole ?: ($cycle->devise_code ?: 'FCFA'));

            $dateEcheance = $tour->date_echeance ? Carbon::parse($tour->date_echeance) : ($tour->date_prevue ? Carbon::parse($tour->date_prevue) : null);
            if (! $dateEcheance) {
                continue;
            }

            // Si la date limite réelle (date_echeance) est dépassée
            if (Carbon::today()->greaterThan($dateEcheance)) {
                foreach ($tour->cotisations as $cotisation) {
                    $reste = max(0, $cotisation->montant_attendu - $cotisation->montant_paye);
                    if ($reste > 0 && ! in_array($cotisation->statut, ['paye', 'payee', 'couverte_par_caution'])) {
                        $cotisation->update(['statut' => 'en_retard']);

                        // Appliquer la règle de pénalité dynamique (condition RETARD_COTISATION)
                        (new PenaliteService)->appliquerRetard($cotisation, $cycle, $tour);

                        // Détecter l'impayé : prélèvement automatique si l'association l'a autorisé, sinon notification.
                        $cautionDispo = Caution::withoutGlobalScopes()
                            ->where('cycle_id', $cycle->id)
                            ->where('member_id', $cotisation->membre_id)
                            ->where('montant_restant', '>', 0)
                            ->whereIn('statut', ['active', 'partiellement_utilisee'])
                            ->first();

                        $autoCaution = (bool) ($cycle->association?->utilisation_automatique_caution);
                        $autoResult = null;
                        if ($autoCaution && $cautionDispo) {
                            $autoResult = (new CautionService)->utiliserPourCotisation(
                                $cotisation,
                                null,
                                "Prélèvement automatique de la caution (impayé tour {$tour->numero})",
                                null
                            );
                            if (! ($autoResult['ok'] ?? false)) {
                                $autoResult = null; // échec => fallback notification
                            }
                        }

                        if (! $autoResult) {
                            $membreNom = $cotisation->membre ? ($cotisation->membre->prenom.' '.$cotisation->membre->nom) : 'Membre #'.$cotisation->membre_id;
                            $notifType = 'impaye_tour_'.$tour->id.'_membre_'.$cotisation->membre_id;
                            $notifExiste = Notification::where('type', $notifType)->exists();

                            if (! $notifExiste) {
                                $destinataires = Users::withoutGlobalScopes()
                                    ->where('association_id', $cycle->association_id)
                                    ->where(function ($q) {
                                        $q->whereIn('role', ['administrateur', 'tresorier'])
                                            ->orWhereHas('roleModel', fn ($rq) => $rq->whereIn('nom', ['administrateur', 'tresorier']));
                                    })
                                    ->get();

                                $msgCaution = $cautionDispo
                                    ? ' Une caution de '.number_format($cautionDispo->montant_restant, 0, ',', ' ')." {$deviseSymbole} est disponible. Souhaitez-vous utiliser cette caution ?"
                                    : ' Aucune caution disponible.';

                                foreach ($destinataires as $dest) {
                                    Notification::create([
                                        'association_id' => $cycle->association_id,
                                        'user_id' => $dest->id,
                                        'type' => $notifType,
                                        'titre' => "Impayé détecté - {$cycle->libelle} (Tour {$tour->numero})",
                                        'message' => "{$membreNom} n'a pas payé sa cotisation ({$reste} {$deviseSymbole} restants).".$msgCaution,
                                        'cycle_id' => $cycle->id,
                                        'tour_id' => $tour->id,
                                        'lue' => false,
                                    ]);
                                }
                            }
                        }
                    }
                }

                // Clôturer le tour automatiquement
                $this->cloturerTour($cycle, $tour, 'Délai de tolérance dépassé (clôture automatique)');
            }
        }
    }

    /**
     * Clôturer un tour et ouvrir le suivant (ou terminer le cycle)
     */
    public function cloturerTour(Cycle $cycle, Tours $tour, ?string $motifForce = null, ?int $userId = null): void
    {
        $tour->loadMissing(['cotisations.membre', 'cycle.devise']);

        foreach ($tour->cotisations as $cotisation) {
            $reste = max(0, (float) $cotisation->montant_attendu - (float) $cotisation->montant_paye);
            if ($reste > 0 && ! in_array($cotisation->statut, ['paye', 'payee', 'couverte_par_caution'])) {
                $cotisation->update(['statut' => 'en_retard']);
                (new PenaliteService)->appliquerRetard($cotisation, $cycle, $tour);
            }
        }

        $tour->update([
            'statut' => $motifForce ? 'cloture_forcee' : 'cloture',
            'cloture_le' => now(),
            'motif_cloture_forcee' => $motifForce,
            'cloture_par' => $userId,
        ]);

        // Ouvrir le tour suivant
        $prochainTour = Tours::where('cycle_id', $cycle->id)
            ->where('numero', $tour->numero + 1)
            ->first();

        if ($prochainTour) {
            $prochainTour->update(['statut' => 'ouvert']);

            Notification::create([
                'type' => 'tour_ouvert',
                'titre' => "Tour {$prochainTour->numero} ouvert — {$cycle->libelle}",
                'message' => "Le tour {$tour->numero} du cycle « {$cycle->libelle} » est clôturé. Le tour {$prochainTour->numero} est désormais ouvert.",
                'cycle_id' => $cycle->id,
                'tour_id' => $prochainTour->id,
                'lue' => false,
            ]);
        } else {
            // Dernier tour : terminer le cycle et restituer les cautions restantes
            $cycle->update(['statut' => 'termine']);

            self::restituerCautionsCycle($cycle);

            Notification::create([
                'association_id' => $cycle->association_id,
                'type' => 'cycle_termine',
                'titre' => "Cycle terminé : {$cycle->libelle}",
                'message' => "Tous les tours du cycle « {$cycle->libelle} » ont été clôturés. Le cycle est terminé.",
                'cycle_id' => $cycle->id,
                'lue' => false,
            ]);
        }
    }

    /**
     * Restituer les cautions restantes à la fin d'un cycle
     */
    public static function restituerCautionsCycle(Cycle $cycle, ?int $userId = null): void
    {
        $cautions = Caution::withoutGlobalScopes()
            ->where('cycle_id', $cycle->id)
            ->where('montant_restant', '>', 0)
            ->where('statut', '!=', 'restituee')
            ->get();

        foreach ($cautions as $caution) {
            $montantRestitue = (float) $caution->montant_restant;
            $caution->update([
                'statut' => 'restituee',
                'date_restitution' => now(),
            ]);

            $montantFmt = number_format($montantRestitue, 0, ',', ' ');
            $deviseSymbole = $cycle->devise_symbole
                ?: ($cycle->devise?->symbole ?: ($cycle->devise_code ?: 'FCFA'));

            Notification::create([
                'association_id' => $cycle->association_id,
                'member_id' => $caution->member_id,
                'type' => 'restitution_caution',
                'titre' => "Caution restituée — {$cycle->libelle}",
                'message' => "Votre caution du cycle {$cycle->libelle} a été restituée. Montant restitué : {$montantFmt} {$deviseSymbole}.",
                'cycle_id' => $cycle->id,
                'lue' => false,
            ]);

            AuditLog::create([
                'association_id' => $cycle->association_id,
                'user_id' => $userId,
                'action' => 'restitution_caution_fin_cycle',
                'model_type' => 'Caution',
                'model_id' => $caution->id,
                'nouvelles_valeurs' => [
                    'cycle_id' => $cycle->id,
                    'member_id' => $caution->member_id,
                    'montant_restitue' => $montantRestitue,
                    'date_restitution' => now()->toDateTimeString(),
                ],
            ]);
        }
    }

    /**
     * Changer le bénéficiaire d'un tour (swap avec un autre tour ou affectation)
     */
    public function changerBeneficiaire(Cycle $cycle, Tours $tour, int $nouveauBeneficiaireId): void
    {
        // Vérifier si le nouveau bénéficiaire est déjà le bénéficiaire d'un autre tour dans ce cycle
        $autreTour = Tours::where('cycle_id', $cycle->id)
            ->where('beneficiaire_id', $nouveauBeneficiaireId)
            ->where('id', '!=', $tour->id)
            ->first();

        $ancienBeneficiaireId = $tour->beneficiaire_id;

        if ($autreTour) {
            // Swap entre les deux tours
            $autreTour->update(['beneficiaire_id' => $ancienBeneficiaireId]);
        }

        $tour->update(['beneficiaire_id' => $nouveauBeneficiaireId]);

        // Mettre à jour aussi le rang dans cycle_member si applicable
        if ($autreTour && $ancienBeneficiaireId) {
            CycleMembers::where('cycle_id', $cycle->id)->where('member_id', $nouveauBeneficiaireId)->update(['rang' => $tour->numero]);
            CycleMembers::where('cycle_id', $cycle->id)->where('member_id', $ancienBeneficiaireId)->update(['rang' => $autreTour->numero]);
        }
    }
}
