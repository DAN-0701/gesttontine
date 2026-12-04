<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToAssociation;

class ReglePenalite extends Model
{
    use BelongsToAssociation;

    protected $table = 'regles_penalites';

    protected $fillable = [
        'association_id',
        'nom',
        'description',
        'action_parametre_id',
        'condition_parametre_id',
        'mode_parametre_id',
        'seuil',
        'valeur',
        'actif',
    ];

    protected $casts = [
        'actif' => 'boolean',
        'seuil' => 'integer',
        'valeur' => 'decimal:2',
    ];

    public function actionParametre()
    {
        return $this->belongsTo(ParametrePenalite::class, 'action_parametre_id');
    }

    public function conditionParametre()
    {
        return $this->belongsTo(ParametrePenalite::class, 'condition_parametre_id');
    }

    public function modeParametre()
    {
        return $this->belongsTo(ParametrePenalite::class, 'mode_parametre_id');
    }

    public function penalites()
    {
        return $this->hasMany(\Modules\Cotisation\Models\Penalites::class, 'regle_penalite_id');
    }
}
