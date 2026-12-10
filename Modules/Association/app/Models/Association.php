<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\User;
use Modules\Members\Models\members as Member;
use Modules\Cycle\Models\Cycle;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cotisation\Models\Paiements;
use Modules\Cotisation\Models\Penalites;

class Association extends Model
{
    use HasFactory;

    protected $table = 'associations';

    protected $fillable = [
        'nom',
        'adresse',
        'numero_depot',
        'telephone',
        'email',
        'logo',
        'informations_admin',
        'moyen_paiement',
        'statut',
    ];

    protected $casts = [
        'statut' => 'string',
    ];

    protected $appends = ['logo_url'];

    /**
     * URL publique du logo de l'association (null si aucun logo).
     */
    public function getLogoUrlAttribute(): ?string
    {
        if (! $this->logo) {
            return null;
        }

        return asset('storage/' . ltrim($this->logo, '/'));
    }

    public function users()
    {
        return $this->hasMany(User::class, 'association_id');
    }

    public function members()
    {
        return $this->hasMany(Member::class, 'association_id');
    }

    public function cycles()
    {
        return $this->hasMany(Cycle::class, 'association_id');
    }

    public function roles()
    {
        return $this->hasMany(Role::class, 'association_id');
    }

    public function permissions()
    {
        return $this->hasMany(Permission::class, 'association_id');
    }

    public function statutsMembres()
    {
        return $this->hasMany(StatutMembre::class, 'association_id');
    }

    public function statutsUsers()
    {
        return $this->hasMany(StatutUser::class, 'association_id');
    }

    public function periodicites()
    {
        return $this->hasMany(Periodicite::class, 'association_id');
    }

    public function devises()
    {
        return $this->hasMany(Devise::class, 'association_id');
    }

    public function reglesPenalites()
    {
        return $this->hasMany(ReglePenalite::class, 'association_id');
    }

    public function parametresPenalites()
    {
        return $this->hasMany(ParametrePenalite::class, 'association_id');
    }

    public function charte()
    {
        return $this->hasOne(Charte::class, 'association_id');
    }

    public function cleAcces()
    {
        return $this->hasOne(CleAcces::class, 'association_id');
    }

    public function cautions()
    {
        return $this->hasMany(Caution::class, 'association_id');
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class, 'association_id');
    }

    public function abonnements()
    {
        return $this->hasMany(\Modules\Abonnement\Models\AssociationAbonnement::class, 'association_id');
    }

    public function auditLogs()
    {
        return $this->hasMany(AuditLog::class, 'association_id');
    }
}
