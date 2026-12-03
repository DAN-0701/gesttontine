<?php

namespace Modules\Cotisation\Models;

use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Model;
use Modules\Cycle\Models\Tours;
use Modules\Members\Models\members;

class Cotisation extends Model
{
    use BelongsToAssociation;

    public $timestamps = false;

    protected $fillable = [
        'association_id',
        'tour_id',
        'membre_id',
        'montant_attendu',
        'montant_paye',
        'statut'
    ];

    public function tour()
    {
        return $this->belongsTo(Tours::class, 'tour_id');
    }

    public function membre()
    {
        return $this->belongsTo(members::class, 'membre_id');
    }

    public function paiements()
    {
        return $this->hasMany(Paiements::class, 'cotisation_id');
    }

    public function penalite()
    {
        return $this->hasOne(Penalites::class, 'cotisation_id');
    }

    public function utilisationsCaution()
    {
        return $this->hasMany(UtilisationCaution::class, 'cotisation_id');
    }
}
