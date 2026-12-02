<?php

namespace Modules\Cotisation\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Users;

class Paiements extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'association_id',
        'type_paiement',
        'cotisation_id',
        'montant',
        'date_paiement',
        'mode',
        'moyen_paiement_id',
        'reference',
        'commentaire',
        'annule',
        'motif_annulation',
        'enregistre_par'
    ];

    public function moyenPaiement()
    {
        return $this->belongsTo(\Modules\Association\Models\MoyenPaiement::class, 'moyen_paiement_id');
    }

    public function cotisation()
    {
        return $this->belongsTo(Cotisation::class, 'cotisation_id');
    }

    public function enregistrePar()
    {
        return $this->belongsTo(Users::class, 'enregistre_par');
    }
}
