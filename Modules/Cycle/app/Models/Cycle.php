<?php

namespace Modules\Cycle\Models;

use App\Models\Users;
use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Model;
use Modules\Members\Models\members;

class cycle extends Model
{
    use BelongsToAssociation;
    public $timestamps = false;

    protected $fillable = [
        'association_id',
        'cycle_parent_id',
        'libelle',
        'montant_cotisation',
        'montant_caution',
        'periodicite',
        'periodicite_id',
        'devise_id',
        'date_debut',
        'date_fin',
        'delai_tolerance_jours',
        'montant_penalite',
        'frais_gestion',
        'statut',
        'createur_id'
    ];

    public function createur()
    {
        return $this->belongsTo(Users::class, 'createur_id');
    }

    public function membres()
    {
        return $this->belongsToMany(members::class, 'cycle_member', 'cycle_id', 'member_id')
                    ->withPivot('rang');
    }

    public function cycleMembers()
    {
        return $this->hasMany(CycleMembers::class, 'cycle_id');
    }

    public function tours()
    {
        return $this->hasMany(Tours::class, 'cycle_id');
    }
}
