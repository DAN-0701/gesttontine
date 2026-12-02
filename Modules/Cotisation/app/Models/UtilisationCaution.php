<?php

namespace Modules\Cotisation\Models;

use App\Models\Users;
use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Model;
use Modules\Association\Models\Caution;

class UtilisationCaution extends Model
{
    use BelongsToAssociation;

    protected $table = 'utilisations_caution';

    protected $fillable = [
        'association_id',
        'caution_id',
        'cotisation_id',
        'montant_utilise',
        'motif',
        'valide_par',
        'date_utilisation',
    ];

    protected $casts = [
        'montant_utilise'  => 'decimal:2',
        'date_utilisation' => 'datetime',
    ];

    public function caution()
    {
        return $this->belongsTo(Caution::class, 'caution_id');
    }

    public function cotisation()
    {
        return $this->belongsTo(Cotisation::class, 'cotisation_id');
    }

    public function validePar()
    {
        return $this->belongsTo(Users::class, 'valide_par');
    }
}
