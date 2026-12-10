<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToAssociation;

class Periodicite extends Model
{
    use BelongsToAssociation;

    protected $table = 'periodicites';

    protected $fillable = [
        'association_id',
        'code_periodicite',
        'description',
        'duree_jours',
        'duree_mois',
        'est_defaut',
        'actif',
    ];

    protected $casts = [
        'est_defaut' => 'boolean',
        'actif' => 'boolean',
    ];
}
