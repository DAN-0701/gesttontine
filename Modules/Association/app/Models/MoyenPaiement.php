<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;

class MoyenPaiement extends Model
{
    protected $table = 'moyens_paiement';

    protected $fillable = [
        'association_id',
        'code_paiement',
        'nom_paiement',
        'description',
        'type_paiement',
        'fournisseur',
        'est_global',
        'plateforme_seulement',
        'statut',
    ];

    protected $casts = [
        'est_global' => 'boolean',
        'plateforme_seulement' => 'boolean',
    ];

    public function association()
    {
        return $this->belongsTo(Association::class, 'association_id');
    }

    public function associationStatuts()
    {
        return $this->hasMany(AssociationMoyenPaiement::class, 'moyen_paiement_id');
    }

    /**
     * Moyens de paiement globaux utilisables pour le paiement ou le renouvellement d'un abonnement.
     *
     * Se base sur les moyens sélectionnés dans « Configuration de l'application » par le Super Admin,
     * avec repli sur les moyens en ligne CinetPay actifs si aucune sélection explicite n'est enregistrée.
     */
    public static function pourAbonnement(bool $avecManuel = false)
    {
        $query = self::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('statut', 'actif')
            ->where('code_paiement', '!=', 'MAIN_EN_MAIN');

        $configuredIds = null;
        try {
            $raw = ParametrePlateforme::valeur('abonnement_moyens_paiement_ids');
            if ($raw !== null && $raw !== '') {
                $decoded = json_decode((string) $raw, true);
                if (is_array($decoded)) {
                    $configuredIds = array_values(array_filter(array_map('intval', $decoded)));
                }
            }
        } catch (\Throwable $e) {
            $configuredIds = null;
        }

        if ($configuredIds !== null) {
            if (empty($configuredIds)) {
                return collect();
            }
            $query->whereIn('id', $configuredIds);
        } elseif (! $avecManuel) {
            $query->where('fournisseur', 'cinetpay')->where('type_paiement', 'en_ligne');
        } else {
            $query->where(function ($q) {
                $q->where('fournisseur', 'cinetpay')
                    ->orWhereIn('code_paiement', ['ESPECES', 'VIREMENT_BANCAIRE']);
            });
        }

        return $query->orderBy('type_paiement')->orderBy('nom_paiement')->get();
    }

    /**
     * Retourne les moyens de paiement disponibles et actifs pour une association donnée
     * (en tenant compte de l'activation/désactivation par l'association pour les moyens globaux).
     */
    public static function actifsPourAssociation(?int $associationId, ?string $type = null)
    {
        $query = self::where('plateforme_seulement', false)
            ->where(function ($q) {
                $q->where('est_global', true)->orWhereNull('association_id');
            });

        if ($type) {
            $query->where('type_paiement', $type);
        }

        $moyens = $query->orderBy('nom_paiement')->get();

        $overrides = $associationId
            ? AssociationMoyenPaiement::where('association_id', $associationId)
                ->pluck('statut', 'moyen_paiement_id')
                ->toArray()
            : [];

        return $moyens->filter(function ($m) use ($overrides) {
            if ($m->statut !== 'actif') {
                return false;
            }

            return ($overrides[$m->id] ?? 'actif') === 'actif';
        })->values();
    }
}
