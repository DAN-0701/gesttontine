<?php

namespace Modules\Association\Models;

use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Model;

class CategorieMembre extends Model
{
    use BelongsToAssociation;

    protected $table = 'categories_membres';

    protected $fillable = [
        'association_id',
        'code_categorie',
        'nom',
        'description',
        'est_defaut',
        'actif',
    ];

    protected $casts = [
        'est_defaut' => 'boolean',
        'actif' => 'boolean',
    ];
}
