<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class CleAcces extends Model
{
    use HasFactory;

    protected $table = 'cles_acces';

    protected $fillable = [
        'association_id',
        'cle',
        'statut',
    ];

    public function association()
    {
        return $this->belongsTo(Association::class, 'association_id');
    }
}
