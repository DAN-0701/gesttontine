<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;

class Devise extends Model
{
    protected $table = 'devises';

    protected $fillable = [
        'association_id',
        'code_devise',
        'nom_devise',
        'symbole',
        'supporte_cinetpay',
        'statut',
        'est_defaut',
    ];

    protected $casts = [
        'supporte_cinetpay' => 'boolean',
        'est_defaut'        => 'boolean',
    ];

    public function associationStatuts()
    {
        return $this->hasMany(AssociationDevise::class, 'devise_id');
    }

    /**
     * Devises globales actives pour une association donnée
     */
    public static function actifsPourAssociation(?int $associationId)
    {
        $devises = self::whereNull('association_id')
            ->where('statut', 'actif')
            ->orderBy('code_devise')
            ->get();

        if (!$associationId) {
            return $devises;
        }

        $overrides = AssociationDevise::where('association_id', $associationId)
            ->get()
            ->keyBy('devise_id');

        return $devises->filter(function ($d) use ($overrides) {
            if ($overrides->has($d->id)) {
                return (bool) $overrides->get($d->id)->est_actif;
            }
            return true;
        })->values();
    }

    /**
     * Devise active (unique) d'une association.
     *
     * Lot 12a : une seule devise est active par association. On privilégie le
     * pivot marqué par défaut, puis le premier pivot actif, puis XOF, puis la
     * première devise globale active.
     */
    public static function defautPourAssociation(?int $associationId): ?self
    {
        if ($associationId) {
            $pivots = AssociationDevise::where('association_id', $associationId)
                ->where('est_actif', true)
                ->with('devise')
                ->get();

            $defautPivot = $pivots->first(fn ($p) => $p->est_defaut);
            $pivot = $defautPivot ?: $pivots->first();

            if ($pivot && $pivot->devise && $pivot->devise->statut === 'actif') {
                return $pivot->devise;
            }
        }

        return self::whereNull('association_id')
            ->where('statut', 'actif')
            ->where('code_devise', 'XOF')
            ->first()
            ?? self::whereNull('association_id')->where('statut', 'actif')->first();
    }

    /**
     * Alias explicite utilisé par les cycles et l'écran des devises.
     */
    public static function activePourAssociation(?int $associationId): ?self
    {
        return self::defautPourAssociation($associationId);
    }
}
