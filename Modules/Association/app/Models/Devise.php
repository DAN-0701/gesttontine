<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToAssociation;

class Devise extends Model
{
    use BelongsToAssociation;

    protected $table = 'devises';

    protected $fillable = [
        'association_id',
        'code_devise',
        'nom_devise',
        'est_defaut',
    ];

    protected $casts = [
        'est_defaut' => 'boolean',
    ];
}
