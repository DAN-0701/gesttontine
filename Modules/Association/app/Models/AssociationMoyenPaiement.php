<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;

class AssociationMoyenPaiement extends Model
{
    protected $table = 'association_moyens_paiement';

    protected $fillable = [
        'association_id',
        'moyen_paiement_id',
        'statut',
    ];

    public function association()
    {
        return $this->belongsTo(Association::class, 'association_id');
    }

    public function moyenPaiement()
    {
        return $this->belongsTo(MoyenPaiement::class, 'moyen_paiement_id');
    }
}
