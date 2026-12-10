<?php

namespace Modules\Abonnement\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Association\Models\Association;

class AssociationAbonnement extends Model
{
    protected $table = 'association_abonnements';

    protected $fillable = [
        'association_id',
        'abonnement_id',
        'date_debut',
        'date_fin',
        'statut',
        'type_changement',
        'ancien_abonnement_id',
    ];

    protected $casts = [
        'date_debut' => 'date',
        'date_fin'   => 'date',
    ];

    public function association()
    {
        return $this->belongsTo(Association::class, 'association_id');
    }

    public function abonnement()
    {
        return $this->belongsTo(Abonnement::class, 'abonnement_id');
    }

    public function ancienAbonnement()
    {
        return $this->belongsTo(Abonnement::class, 'ancien_abonnement_id');
    }
}
