<?php

namespace Modules\Abonnement\Models;

use Illuminate\Database\Eloquent\Model;

class Abonnement extends Model
{
    protected $table = 'abonnements';

    protected $fillable = [
        'nom',
        'description',
        'montant',
        'duree_mois',
        'frais_gestion_cycle',
        'statut',
    ];

    protected $casts = [
        'montant'             => 'decimal:2',
        'frais_gestion_cycle' => 'decimal:2',
        'duree_mois'          => 'integer',
    ];

    public function souscriptions()
    {
        return $this->hasMany(SouscriptionAbonnement::class, 'abonnement_id');
    }

    public function associationAbonnements()
    {
        return $this->hasMany(AssociationAbonnement::class, 'abonnement_id');
    }
}
