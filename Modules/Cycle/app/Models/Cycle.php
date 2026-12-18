<?php

namespace Modules\Cycle\Models;

use App\Models\Users;
use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Model;
use Modules\Association\Models\Association;
use Modules\Association\Models\Devise;
use Modules\Association\Models\Periodicite;
use Modules\Members\Models\members;

class cycle extends Model
{
    use BelongsToAssociation;

    public $timestamps = false;

    protected $casts = [
        'statuts_autorises' => 'array',
    ];

    protected $fillable = [
        'association_id',
        'cycle_parent_id',
        'libelle',
        'montant_cotisation',
        'montant_caution',
        'statuts_autorises',
        'periodicite',
        'periodicite_id',
        'devise_id',
        'devise_code',
        'devise_symbole',
        'date_debut',
        'date_fin',
        'delai_tolerance_jours',
        'montant_penalite',
        'frais_gestion',
        'statut',
        'createur_id',
    ];

    public function createur()
    {
        return $this->belongsTo(Users::class, 'createur_id');
    }

    public function association()
    {
        return $this->belongsTo(Association::class, 'association_id');
    }

    public function devise()
    {
        return $this->belongsTo(Devise::class, 'devise_id');
    }

    /**
     * Périodicité paramétrée par l'association (durées réelles du tour).
     */
    public function periodiciteDetails()
    {
        return $this->belongsTo(Periodicite::class, 'periodicite_id')->withoutGlobalScopes();
    }

    /**
     * Symbole de la devise figée dans le cycle, avec repli historique FCFA.
     */
    public function getDeviseSymboleAfficheAttribute(): string
    {
        return $this->devise_symbole
            ?: ($this->devise?->symbole ?: ($this->devise_code ?: 'FCFA'));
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
