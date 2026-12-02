<?php

namespace Modules\Cotisation\Models;

use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Model;
use Modules\Association\Models\MoyenPaiement;
use Modules\Cycle\Models\cycle as Cycle;
use Modules\Members\Models\members as Member;

class TransactionEnLigne extends Model
{
    use BelongsToAssociation;

    protected $table = 'transactions_en_ligne';

    protected $fillable = [
        'association_id',
        'transaction_id',
        'gateway',
        'moyen_paiement_id',
        'member_id',
        'cycle_id',
        'type_objet',
        'cotisation_ids',
        'montant',
        'devise',
        'statut',
        'payment_url',
        'payment_token',
        'metadata',
        'payload_retour',
        'confirmed_at',
    ];

    protected $casts = [
        'cotisation_ids' => 'array',
        'metadata'       => 'array',
        'payload_retour' => 'array',
        'montant'        => 'decimal:2',
        'confirmed_at'   => 'datetime',
    ];

    public function member()
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    public function cycle()
    {
        return $this->belongsTo(Cycle::class, 'cycle_id');
    }

    public function moyenPaiement()
    {
        return $this->belongsTo(MoyenPaiement::class, 'moyen_paiement_id');
    }
}
