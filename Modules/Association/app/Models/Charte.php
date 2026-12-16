<?php

namespace Modules\Association\Models;

use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Model;

class Charte extends Model
{
    use BelongsToAssociation;

    protected $table = 'chartes';

    protected $fillable = [
        'association_id',
        'contenu',
        'doc_charte',
        'doc_organigramme',
        'contenu_organigramme',
    ];

    protected $appends = ['doc_charte_url', 'doc_organigramme_url'];

    public function getDocCharteUrlAttribute(): ?string
    {
        if (! $this->doc_charte) {
            return null;
        }

        if (str_starts_with($this->doc_charte, 'http://') || str_starts_with($this->doc_charte, 'https://') || str_starts_with($this->doc_charte, '/storage/')) {
            return $this->doc_charte;
        }

        return asset('storage/'.ltrim($this->doc_charte, '/'));
    }

    public function getDocOrganigrammeUrlAttribute(): ?string
    {
        if (! $this->doc_organigramme) {
            return null;
        }

        if (str_starts_with($this->doc_organigramme, 'http://') || str_starts_with($this->doc_organigramme, 'https://') || str_starts_with($this->doc_organigramme, '/storage/')) {
            return $this->doc_organigramme;
        }

        return asset('storage/'.ltrim($this->doc_organigramme, '/'));
    }
}
