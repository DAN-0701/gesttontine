<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ParametrePenalite extends Model
{
    /**
     * Catalogue unique des actions, conditions et modes de pénalités.
     *
     * Un enregistrement avec association_id = NULL est un paramètre global.
     * Un enregistrement avec association_id = X est un paramètre propre à l'association X
     * qui prend le pas sur le paramètre global de même (categorie, code).
     */
    protected $table = 'parametres_penalites';

    protected $fillable = [
        'association_id',
        'categorie',
        'code',
        'nom',
        'description',
        'unite_valeur',
        'autorise_automatique',
        'autorise_manuelle',
        'actif',
    ];

    protected $casts = [
        'autorise_automatique' => 'boolean',
        'autorise_manuelle' => 'boolean',
        'actif' => 'boolean',
    ];

    public function association()
    {
        return $this->belongsTo(Association::class, 'association_id');
    }

    /**
     * Paramètres globaux + paramètres de l'association, le paramètre
     * spécifique à l'association étant prioritaire en cas de doublon.
     */
    public function scopeVisiblesPour(Builder $query, ?int $associationId): Builder
    {
        if ($associationId === null) {
            return $query->whereNull('parametres_penalites.association_id');
        }

        return $query->where(function (Builder $query) use ($associationId) {
            $query->where('parametres_penalites.association_id', $associationId)
                ->orWhere(function (Builder $query) use ($associationId) {
                    $query->whereNull('parametres_penalites.association_id')
                        ->whereNotExists(function ($subquery) use ($associationId) {
                            $subquery->selectRaw('1')
                                ->from('parametres_penalites as specifique')
                                ->whereColumn('specifique.categorie', 'parametres_penalites.categorie')
                                ->whereColumn('specifique.code', 'parametres_penalites.code')
                                ->where('specifique.association_id', $associationId);
                        });
                });
        });
    }

    public function scopeCategorie(Builder $query, string $categorie): Builder
    {
        return $query->where('parametres_penalites.categorie', $categorie);
    }

    public function scopeActif(Builder $query): Builder
    {
        return $query->where('parametres_penalites.actif', true);
    }
}
