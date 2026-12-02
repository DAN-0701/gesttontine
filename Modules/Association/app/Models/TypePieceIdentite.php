<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToAssociation;

class TypePieceIdentite extends Model
{
    use BelongsToAssociation;

    protected $table = 'types_pieces_identite';

    protected $fillable = [
        'association_id',
        'code_piece',
        'nom_piece',
        'description',
        'statut',
    ];

    protected $casts = [
        'statut' => 'boolean',
    ];

    public function association()
    {
        return $this->belongsTo(Association::class, 'association_id');
    }
}
