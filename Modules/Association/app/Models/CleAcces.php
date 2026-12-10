<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class CleAcces extends Model
{
    use HasFactory;

    protected $table = 'cles_acces';

    protected $fillable = [
        'association_id',
        'cle',
        'cle_chiffree',
        'cle_hash',
        'statut',
    ];

    /**
     * On ne sérialise jamais le hash ni la valeur chiffrée : seule la clé en
     * clair (calculée) est exposée, et uniquement quand on la demande.
     */
    protected $hidden = [
        'cle_chiffree',
        'cle_hash',
    ];

    protected $appends = ['cle'];

    /**
     * Écrit la clé sous forme chiffrée + hash. La colonne `cle` reste vide :
     * aucune valeur en clair n'est stockée.
     */
    public function setCleAttribute(?string $value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['cle_chiffree'] = null;
            $this->attributes['cle_hash'] = null;

            return;
        }

        $this->attributes['cle_chiffree'] = Crypt::encryptString($value);
        $this->attributes['cle_hash'] = self::hashKey($value);
    }

    /**
     * Réaffiche la clé en clair à partir de sa version chiffrée.
     */
    public function getCleAttribute(): ?string
    {
        $chiffree = $this->attributes['cle_chiffree'] ?? null;

        if (empty($chiffree)) {
            return null;
        }

        try {
            return Crypt::decryptString($chiffree);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function hashKey(string $cle): string
    {
        return hash('sha256', trim($cle));
    }

    public static function findByCle(string $cle): ?self
    {
        return static::where('cle_hash', self::hashKey($cle))->first();
    }

    public function association()
    {
        return $this->belongsTo(Association::class, 'association_id');
    }
}
