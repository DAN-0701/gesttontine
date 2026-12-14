<?php

namespace Modules\Association\Models;

use App\Models\Users;
use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Model;

class DemandeAssistance extends Model
{
    use BelongsToAssociation;

    protected $table = 'demandes_assistance';

    public const TYPE_LECTURE_SEULE = 'lecture_seule';

    public const TYPE_COMPLETE = 'complete';

    public const STATUT_EN_ATTENTE = 'en_attente';

    public const STATUT_ACCEPTEE = 'acceptee';

    public const STATUT_REFUSEE = 'refusee';

    public const STATUT_ANNULEE = 'annulee';

    public const STATUT_EXPIREE = 'expiree';

    protected $fillable = [
        'association_id',
        'super_admin_id',
        'motif',
        'type_assistance',
        'statut',
        'date_demande',
        'date_reponse',
        'repondu_par',
        'commentaire_reponse',
    ];

    protected $casts = [
        'date_demande' => 'datetime',
        'date_reponse' => 'datetime',
    ];

    public static function types(): array
    {
        return [
            self::TYPE_LECTURE_SEULE => 'Lecture seule',
            self::TYPE_COMPLETE => 'Assistance complète',
        ];
    }

    public function libelleType(): string
    {
        return static::types()[$this->type_assistance] ?? $this->type_assistance;
    }

    public function association()
    {
        return $this->belongsTo(Association::class, 'association_id');
    }

    public function superAdmin()
    {
        return $this->belongsTo(Users::class, 'super_admin_id')->withoutGlobalScopes();
    }

    public function repondeur()
    {
        return $this->belongsTo(Users::class, 'repondu_par')->withoutGlobalScopes();
    }

    public function autorisation()
    {
        return $this->hasOne(AutorisationAssistance::class, 'demande_assistance_id');
    }

    public function estEnAttente(): bool
    {
        return $this->statut === self::STATUT_EN_ATTENTE;
    }
}
