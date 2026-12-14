<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;

class ParametrePlateforme extends Model
{
    protected $table = 'parametres_plateforme';

    protected $fillable = [
        'cle',
        'valeur',
    ];

    public const DUREE_ASSISTANCE_CLE = 'assistance_duree_heures';

    public const DUREE_ASSISTANCE_DEFAUT = 24;

    public static function valeur(string $cle, mixed $defaut = null): mixed
    {
        $parametre = static::query()->where('cle', $cle)->first();

        return $parametre?->valeur ?? $defaut;
    }

    public static function definir(string $cle, mixed $valeur): self
    {
        return static::query()->updateOrCreate(
            ['cle' => $cle],
            ['valeur' => $valeur === null ? null : (string) $valeur],
        );
    }

    /**
     * Durée par défaut d'une autorisation d'assistance, exprimée en heures.
     */
    public static function dureeAssistanceHeures(): int
    {
        $valeur = (int) static::valeur(static::DUREE_ASSISTANCE_CLE, static::DUREE_ASSISTANCE_DEFAUT);

        return max(1, min(720, $valeur));
    }
}
