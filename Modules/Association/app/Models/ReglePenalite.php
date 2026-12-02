<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToAssociation;

class ReglePenalite extends Model
{
    use BelongsToAssociation;

    protected $table = 'regles_penalites';

    protected $fillable = [
        'association_id',
        'nom',
        'description',
        'action_a_effectuer',
        'condition_application',
        'valeur',
        'actif',
    ];

    protected $casts = [
        'actif' => 'boolean',
        'valeur' => 'decimal:2',
    ];
}
