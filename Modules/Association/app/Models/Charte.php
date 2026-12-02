<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToAssociation;

class Charte extends Model
{
    use BelongsToAssociation;

    protected $table = 'chartes';

    protected $fillable = [
        'association_id',
        'contenu',
        'doc_charte',
        'doc_organigramme',
        'contenu_organigramme',
    ];
}
