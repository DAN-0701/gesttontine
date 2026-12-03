<?php

namespace Modules\Members\Models;

use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Model;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cycle\Models\cycle;
use Modules\Cycle\Models\CycleMembers;
use Modules\Cycle\Models\tours;

class members extends Model
{
    use BelongsToAssociation;
    /**
     * The attributes that are mass assignable.
     */
    public $timestamps = false;
    protected $fillable = [
        'association_id',
        'nom',
        'prenom',
        'email',
        'telephone',
        'adresse',
        'date_adhesion',
        'statut',
        'statut_id',
        'type_piece_identite',
        'numero_piece_identite',
        'user_id',
    ];

    public function association()
    {
        return $this->belongsTo(\Modules\Association\Models\Association::class, 'association_id');
    }

    public function user()
    {
        return $this->belongsTo(\App\Models\Users::class, 'user_id');
    }

    public function account()
    {
        return $this->hasOne(\Modules\Association\Models\MemberAccount::class, 'member_id');
    }
    public function cycle(){
        return $this->belongsToMany(cycle::class, 'cycle_member', 'member_id', 'cycle_id')->withPivot('rang');
    }
    public function cycleMembers(){
        return $this->hasMany(CycleMembers::class);
    }
    public function cotisation(){
        return $this->hasMany(Cotisation::class);
    }
    public function toursbeneficiaire(){
        return $this->hasMany(tours::class,'beneficiaire_id');
    }
}
