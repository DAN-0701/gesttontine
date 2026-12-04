<?php

namespace Modules\Cotisation\Services;

use App\Models\Users;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\ReglePenalite;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cotisation\Models\Penalites;
use Modules\Cycle\Models\Cycle;
use Modules\Cycle\Models\Tours;
use Modules\Members\Models\members;

class PenaliteService
{
    public const STATUT_DUE = 'due';
    public const STATUT_APPLIQUEE = 'appliquee';
    public const STATUT_PAYEE = 'payee';
    public const STATUT_ANNULEE = 'annulee';

    /**
     * Actions non financières qui produisent une sanction d'une durée déterminée.
     */
    private const ACTIONS_A_DUREE = [
        'SUSPENSION_VOTE',
        'SUSPENSION_PARTICIPATION',
        'EXCLUSION_TEMPORAIRE',
        'BLOCAGE_COTISATION',
    ];

    /**
     * Application automatique d'une pénalité de retard de cotisation.
     * Seule la condition RETARD_COTISATION est traitée automatiquement.
     */
    public function appliquerRetard(Cotisation $cotisation, ?Cycle $cycle = null, ?Tours $tour = null): ?Penalites
    {
        $tour = $tour ?: $cotisation->tour;
        $cycle = $cycle ?: $tour?->cycle;

        $associationId = $cotisation->association_id ?? $cycle?->association_id;
        if ($associationId === null) {
            return null;
        }

        $cleIdempotence = 'retard_cotisation:' . $cotisation->id;

        $dejaPenalisee = Penalites::withoutGlobalScopes()
            ->where(function ($query) use ($cotisation, $cleIdempotence) {
                $query->where('cle_idempotence', $cleIdempotence)
                    ->orWhere(function ($query) use ($cotisation) {
                        $query->where('cotisation_id', $cotisation->id)
                            ->where('statut', '!=', self::STATUT_ANNULEE);
                    });
            })
            ->exists();

        if ($dejaPenalisee) {
            return null;
        }

        $joursRetard = 0;
        $dateApplication = Carbon::today();

        if ($tour?->date_echeance) {
            $joursRetard = max(0, (int) Carbon::parse($tour->date_echeance)->startOfDay()->diffInDays($dateApplication, false));
        }

        $regle = $this->trouverRegleRetardAutomatique((int) $associationId, $joursRetard);

        $montant = null;
        $dateFin = null;
        $regleId = null;
        $statut = self::STATUT_DUE;
        $commentaire = null;

        if ($regle) {
            $regleId = $regle->id;
            $montant = $this->calculerMontant($regle, $cotisation);
            $dateFin = $this->calculerDateFin($dateApplication, $regle);
            $statut = $montant !== null ? self::STATUT_DUE : self::STATUT_APPLIQUEE;
            $commentaire = "Application automatique de la règle « {$regle->nom} ».";
        } elseif ($cycle && (float) $cycle->montant_penalite > 0) {
            // Compatibilité avec l'ancien paramétrage du cycle.
            $montant = (float) $cycle->montant_penalite;
            $commentaire = 'Application automatique (paramétrage du cycle).';
        } else {
            return null;
        }

        $penalite = Penalites::withoutGlobalScopes()->create([
            'association_id' => $associationId,
            'membre_id' => $cotisation->membre_id,
            'cycle_id' => $cycle?->id,
            'tour_id' => $tour?->id,
            'cotisation_id' => $cotisation->id,
            'regle_penalite_id' => $regleId,
            'montant' => $montant,
            'statut' => $statut,
            'date_application' => $dateApplication->toDateString(),
            'date_fin' => $dateFin?->toDateString(),
            'commentaire_application' => $commentaire,
            'cle_idempotence' => $cleIdempotence,
        ]);

        $this->journaliser($penalite, 'penalite_automatique', null, [
            'regle_penalite_id' => $regleId,
            'jours_retard' => $joursRetard,
        ]);

        return $penalite;
    }

    /**
     * Application manuelle d'une sanction ou d'une pénalité à partir d'une règle.
     */
    public function appliquerManuellement(array $data, ?Users $user = null, ?int $associationId = null): Penalites
    {
        $regle = ReglePenalite::withoutGlobalScopes()
            ->with(['actionParametre', 'conditionParametre', 'modeParametre'])
            ->find($data['regle_penalite_id'] ?? null);

        if (!$regle) {
            throw ValidationException::withMessages([
                'regle_penalite_id' => 'La règle de pénalité sélectionnée est introuvable.',
            ]);
        }

        if ($associationId !== null && (int) $regle->association_id !== $associationId) {
            throw ValidationException::withMessages([
                'regle_penalite_id' => 'Cette règle n\'appartient pas à votre association.',
            ]);
        }

        if (!$regle->actif) {
            throw ValidationException::withMessages([
                'regle_penalite_id' => 'Cette règle de pénalité est désactivée.',
            ]);
        }

        $membre = members::withoutGlobalScopes()->find($data['membre_id'] ?? null);
        if (!$membre) {
            throw ValidationException::withMessages([
                'membre_id' => 'Le membre sélectionné est introuvable.',
            ]);
        }

        if ($associationId !== null && (int) $membre->association_id !== $associationId) {
            throw ValidationException::withMessages([
                'membre_id' => 'Ce membre n\'appartient pas à votre association.',
            ]);
        }

        $cotisation = null;
        if (!empty($data['cotisation_id'])) {
            $cotisation = Cotisation::withoutGlobalScopes()->find($data['cotisation_id']);
            if (!$cotisation || (int) $cotisation->association_id !== (int) $membre->association_id) {
                throw ValidationException::withMessages([
                    'cotisation_id' => 'La cotisation sélectionnée est invalide.',
                ]);
            }
        }

        $dateApplication = !empty($data['date_application'])
            ? Carbon::parse($data['date_application'])
            : Carbon::today();

        $montant = $this->calculerMontant(
            $regle,
            $cotisation,
            isset($data['montant']) && $data['montant'] !== '' ? (float) $data['montant'] : null
        );

        $dateFin = !empty($data['date_fin'])
            ? Carbon::parse($data['date_fin'])
            : $this->calculerDateFin($dateApplication, $regle);

        $statut = $montant !== null ? self::STATUT_DUE : self::STATUT_APPLIQUEE;

        $penalite = Penalites::withoutGlobalScopes()->create([
            'association_id' => $membre->association_id,
            'membre_id' => $membre->id,
            'cycle_id' => $cotisation?->tour?->cycle_id ?? $data['cycle_id'] ?? null,
            'tour_id' => $cotisation?->tour_id ?? $data['tour_id'] ?? null,
            'cotisation_id' => $cotisation?->id,
            'regle_penalite_id' => $regle->id,
            'montant' => $montant,
            'statut' => $statut,
            'date_application' => $dateApplication->toDateString(),
            'date_fin' => $dateFin?->toDateString(),
            'commentaire_application' => $data['commentaire_application'] ?? null,
            'applique_par' => $user?->id ?? Auth::id(),
        ]);

        $this->journaliser($penalite, 'penalite_manuelle', $user?->id ?? Auth::id(), [
            'regle_penalite_id' => $regle->id,
            'commentaire_application' => $data['commentaire_application'] ?? null,
        ]);

        return $penalite;
    }

    /**
     * Calcule le montant d'une action financière.
     * Retourne null pour les actions non financières.
     */
    public function calculerMontant(ReglePenalite $regle, ?Cotisation $cotisation = null, ?float $montantForce = null): ?float
    {
        $code = $regle->actionParametre?->code;

        if ($montantForce !== null && in_array($code, ['AMENDE', 'AMENDE_POURCENTAGE'], true)) {
            return round($montantForce, 2);
        }

        return match ($code) {
            'AMENDE' => round((float) ($regle->valeur ?? 0), 2),
            'AMENDE_POURCENTAGE' => round(
                (float) ($cotisation?->montant_attendu ?? 0) * ((float) ($regle->valeur ?? 0)) / 100,
                2
            ),
            default => null,
        };
    }

    /**
     * Calcule la date de fin d'une sanction non financière à durée déterminée.
     */
    public function calculerDateFin(Carbon $dateApplication, ReglePenalite $regle): ?Carbon
    {
        $code = $regle->actionParametre?->code;
        $duree = (int) ($regle->valeur ?? 0);

        if ($duree <= 0 || !in_array($code, self::ACTIONS_A_DUREE, true)) {
            return null;
        }

        return $dateApplication->copy()->addDays($duree);
    }

    /**
     * Trace une action liée à une pénalité dans le journal d'audit.
     */
    public function journaliser(Penalites $penalite, string $action, ?int $userId = null, array $contexte = []): void
    {
        AuditLog::create([
            'association_id' => $penalite->association_id,
            'user_id' => $userId ?? Auth::id(),
            'action' => $action,
            'model_type' => 'Penalites',
            'model_id' => $penalite->id,
            'nouvelles_valeurs' => array_merge([
                'penalite_id' => $penalite->id,
                'membre_id' => $penalite->membre_id,
                'regle_penalite_id' => $penalite->regle_penalite_id,
                'montant' => $penalite->montant,
                'statut' => $penalite->statut,
                'date_application' => $penalite->date_application,
                'date_fin' => $penalite->date_fin,
            ], $contexte),
        ]);
    }

    private function trouverRegleRetardAutomatique(int $associationId, int $joursRetard): ?ReglePenalite
    {
        return ReglePenalite::withoutGlobalScopes()
            ->with(['actionParametre', 'conditionParametre', 'modeParametre'])
            ->where('association_id', $associationId)
            ->where('actif', true)
            ->whereHas('conditionParametre', fn ($query) => $query->where('code', 'RETARD_COTISATION'))
            ->where(function ($query) {
                $query->whereNull('mode_parametre_id')
                    ->orWhereHas('modeParametre', fn ($mode) => $mode->where('autorise_automatique', true));
            })
            ->where(function ($query) use ($joursRetard) {
                $query->whereNull('seuil')
                    ->orWhere('seuil', '<=', $joursRetard);
            })
            ->orderByDesc('seuil')
            ->orderBy('id')
            ->first();
    }
}
