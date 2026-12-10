<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToAssociation;

class StatutMembre extends Model
{
    use BelongsToAssociation;

    protected $table = 'statuts_membres';

    protected $fillable = [
        'association_id',
        'code_statut',
        'description_statut',
        'est_defaut',
        'actif',
    ];

    protected $casts = [
        'est_defaut' => 'boolean',
        'actif' => 'boolean',
    ];
}
