<?php

namespace Modules\Association\Models;

use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Model;

class ModeleCaution extends Model
{
    use BelongsToAssociation;

    protected $table = 'modeles_cautions';

    protected $fillable = [
        'association_id',
        'devise_id',
        'nom',
        'montant',
        'description',
        'est_actif',
    ];

    protected $casts = [
        'montant'  => 'decimal:2',
        'est_actif' => 'boolean',
    ];

    public function devise()
    {
        return $this->belongsTo(Devise::class, 'devise_id');
    }
}
