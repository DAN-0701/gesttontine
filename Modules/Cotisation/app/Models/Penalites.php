<?php

namespace Modules\Cotisation\Models;

use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Model;
use App\Models\Users;
use Modules\Association\Models\ReglePenalite;

class Penalites extends Model
{
    use BelongsToAssociation;

    protected $fillable = [
        'association_id',
        'membre_id',
        'cycle_id',
        'tour_id',
        'cotisation_id',
        'regle_penalite_id',
        'montant',
        'statut',
        'date_application',
        'date_fin',
        'date_paiement',
        'motif_annulation',
        'commentaire_application',
        'applique_par',
        'traite_par',
        'cle_idempotence',
    ];

    protected $casts = [
        'montant' => 'decimal:2',
    ];

    public function membre()
    {
        return $this->belongsTo(\Modules\Members\Models\members::class, 'membre_id');
    }

    public function cycle()
    {
        return $this->belongsTo(\Modules\Cycle\Models\Cycle::class, 'cycle_id');
    }

    public function tour()
    {
        return $this->belongsTo(\Modules\Cycle\Models\Tours::class, 'tour_id');
    }

    public function cotisation()
    {
        return $this->belongsTo(Cotisation::class, 'cotisation_id');
    }

    public function reglePenalite()
    {
        return $this->belongsTo(ReglePenalite::class, 'regle_penalite_id');
    }

    public function appliquePar()
    {
        return $this->belongsTo(Users::class, 'applique_par');
    }

    public function traitePar()
    {
        return $this->belongsTo(Users::class, 'traite_par');
    }
}
