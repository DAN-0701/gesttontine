<?php

namespace Modules\Abonnement\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Association\Models\CleAcces;

class SouscriptionAbonnement extends Model
{
    protected $table = 'souscriptions_abonnement';

    protected $fillable = [
        'abonnement_id',
        'association_id',
        'nom',
        'prenom',
        'email',
        'telephone',
        'montant_paye',
        'reference_paiement',
        'cle_acces_id',
        'statut',
        'date_souscription',
    ];

    protected $casts = [
        'montant_paye'      => 'decimal:2',
        'date_souscription' => 'datetime',
    ];

    public function abonnement()
    {
        return $this->belongsTo(Abonnement::class, 'abonnement_id');
    }

    public function cleAcces()
    {
        return $this->belongsTo(CleAcces::class, 'cle_acces_id');
    }

    public function association()
    {
        return $this->belongsTo(\Modules\Association\Models\Association::class, 'association_id');
    }
}
