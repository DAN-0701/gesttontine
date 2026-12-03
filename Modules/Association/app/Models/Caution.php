<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToAssociation;
use Modules\Members\Models\members as Member;
use Modules\Cycle\Models\Cycle;

class Caution extends Model
{
    use BelongsToAssociation;

    protected $table = 'cautions';

    protected $fillable = [
        'association_id',
        'member_id',
        'cycle_id',
        'montant_initial',
        'montant_restant',
        'date_depot',
        'date_restitution',
        'statut',
    ];

    protected $casts = [
        'montant_initial'  => 'decimal:2',
        'montant_restant'  => 'decimal:2',
        'date_depot'       => 'date',
        'date_restitution' => 'datetime',
    ];

    public function member()
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    public function cycle()
    {
        return $this->belongsTo(Cycle::class, 'cycle_id');
    }
}
