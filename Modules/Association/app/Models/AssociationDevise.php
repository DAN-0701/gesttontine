<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;

class AssociationDevise extends Model
{
    protected $table = 'association_devises';

    protected $fillable = [
        'association_id',
        'devise_id',
        'est_actif',
        'est_defaut',
    ];

    protected $casts = [
        'est_actif'  => 'boolean',
        'est_defaut' => 'boolean',
    ];

    public function association()
    {
        return $this->belongsTo(Association::class, 'association_id');
    }

    public function devise()
    {
        return $this->belongsTo(Devise::class, 'devise_id');
    }
}
