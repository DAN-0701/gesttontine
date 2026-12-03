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
        'statut',
    ];

    protected $casts = [
        'est_global' => 'boolean',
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
     * Retourne les moyens de paiement disponibles et actifs pour une association donnée
     * (en tenant compte de l'activation/désactivation par l'association pour les moyens globaux).
     */
    public static function actifsPourAssociation(?int $associationId, ?string $type = null)
    {
        $query = self::where(function ($q) {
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
