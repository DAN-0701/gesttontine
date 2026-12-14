<?php

namespace Modules\Association\Models;

use App\Models\Users;
use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Model;

class AutorisationAssistance extends Model
{
    use BelongsToAssociation;

    protected $table = 'autorisations_assistance';

    public const STATUT_ACTIVE = 'active';

    public const STATUT_EXPIREE = 'expiree';

    public const STATUT_REVOQUEE = 'revoquee';

    /**
     * Autorisation consommée par une sortie explicite du mode assistance.
     * Elle ne peut plus être réutilisée : une nouvelle demande est requise.
     */
    public const STATUT_TERMINEE = 'terminee';

    protected $fillable = [
        'demande_assistance_id',
        'association_id',
        'super_admin_id',
        'type_assistance',
        'date_autorisation',
        'date_expiration',
        'statut',
        'date_revocation',
        'revoque_par',
        'date_debut_utilisation',
        'date_fin_utilisation',
    ];

    protected $casts = [
        'date_autorisation' => 'datetime',
        'date_expiration' => 'datetime',
        'date_revocation' => 'datetime',
        'date_debut_utilisation' => 'datetime',
        'date_fin_utilisation' => 'datetime',
    ];

    public function association()
    {
        return $this->belongsTo(Association::class, 'association_id');
    }

    public function superAdmin()
    {
        return $this->belongsTo(Users::class, 'super_admin_id')->withoutGlobalScopes();
    }

    public function demande()
    {
        return $this->belongsTo(DemandeAssistance::class, 'demande_assistance_id');
    }

    public function estActive(): bool
    {
        return $this->statut === self::STATUT_ACTIVE
            && $this->date_expiration !== null
            && $this->date_expiration->isFuture()
            && $this->date_fin_utilisation === null;
    }

    public function estLectureSeule(): bool
    {
        return $this->type_assistance === DemandeAssistance::TYPE_LECTURE_SEULE;
    }

    public function libelleType(): string
    {
        return DemandeAssistance::types()[$this->type_assistance] ?? $this->type_assistance;
    }
}
