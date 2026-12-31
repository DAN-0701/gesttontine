<?php

namespace Modules\Members\Models;

use App\Models\Users;
use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Model;
use Modules\Association\Models\Association;
use Modules\Association\Models\CategorieMembre;
use Modules\Association\Models\MemberAccount;
use Modules\Association\Models\StatutMembre;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cycle\Models\cycle;
use Modules\Cycle\Models\CycleMembers;
use Modules\Cycle\Models\tours;

class members extends Model
{
    use BelongsToAssociation;

    /**
     * The attributes that are mass assignable.
     */
    public $timestamps = false;

    protected $fillable = [
        'association_id',
        'nom',
        'prenom',
        'email',
        'telephone',
        'pays_residence',
        'adresse',
        'date_adhesion',
        'statut',
        'statut_id',
        'motif_suspension',
        'desactivation_fin',
        'statut_modifie_par',
        'categorie_membre_id',
        'type_piece_identite',
        'numero_piece_identite',
        'verification_documentaire_statut',
        'user_id',
        'en_attente_rattachement',
    ];

    protected $casts = [
        'desactivation_fin' => 'datetime',
    ];

    protected $appends = [
        'statut_nom',
        'statut_code',
        'actif',
    ];

    public function association()
    {
        return $this->belongsTo(Association::class, 'association_id');
    }

    public function user()
    {
        return $this->belongsTo(Users::class, 'user_id');
    }

    public function statutModel()
    {
        return $this->belongsTo(StatutMembre::class, 'statut_id');
    }

    public function categorieModel()
    {
        return $this->belongsTo(CategorieMembre::class, 'categorie_membre_id');
    }

    private bool $statutResolu = false;

    private ?StatutMembre $statutReference = null;

    private function resolveStatutReference(): ?StatutMembre
    {
        if ($this->statutResolu) {
            return $this->statutReference;
        }

        $this->statutResolu = true;
        $this->statutReference = $this->statut_id
            ? StatutMembre::withoutGlobalScopes()->find($this->statut_id)
            : null;

        return $this->statutReference;
    }

    /**
     * Code technique du statut (actif, desactive, radie, suspendu...).
     */
    public function getStatutCodeAttribute(): string
    {
        $statut = $this->resolveStatutReference();

        return strtolower($statut?->code_statut ?: ($this->statut ?: 'actif'));
    }

    /**
     * Libellé lisible du statut.
     */
    public function getStatutNomAttribute(): string
    {
        $statut = $this->resolveStatutReference();

        if ($statut) {
            return $statut->description_statut ?: $statut->code_statut;
        }

        return $this->statut === 'actif' ? 'Actif' : 'Désactivé';
    }

    public function getActifAttribute(): bool
    {
        return $this->statut_code === 'actif';
    }

    public function account()
    {
        return $this->hasOne(MemberAccount::class, 'member_id');
    }

    public function identityDocuments()
    {
        return $this->hasMany(MemberIdentityDocument::class, 'member_id')->latest('id');
    }

    public function latestIdentityDocument()
    {
        return $this->hasOne(MemberIdentityDocument::class, 'member_id')->latestOfMany('id');
    }

    public function cycle()
    {
        return $this->belongsToMany(cycle::class, 'cycle_member', 'member_id', 'cycle_id')->withPivot('rang');
    }

    public function cycleMembers()
    {
        return $this->hasMany(CycleMembers::class);
    }

    public function cotisation()
    {
        return $this->hasMany(Cotisation::class);
    }

    public function toursbeneficiaire()
    {
        return $this->hasMany(tours::class, 'beneficiaire_id');
    }
}
