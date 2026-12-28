<?php

namespace Modules\Members\Models;

use App\Models\Users;
use App\Traits\BelongsToAssociation;
use Illuminate\Database\Eloquent\Model;
use Modules\Association\Models\Association;
use Modules\Association\Models\TypePieceIdentite;

class MemberIdentityDocument extends Model
{
    use BelongsToAssociation;

    protected $table = 'member_identity_documents';

    protected $fillable = [
        'member_id',
        'association_id',
        'type_piece_identite_id',
        'code_piece_declare',
        'numero_piece',
        'recto_path',
        'verso_path',
        'verification_status',
        'ocr_result',
        'verified_at',
        'verified_by',
    ];

    protected $hidden = [
        'recto_path',
        'verso_path',
    ];

    protected function casts(): array
    {
        return [
            'ocr_result' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    public function member()
    {
        return $this->belongsTo(members::class, 'member_id');
    }

    public function association()
    {
        return $this->belongsTo(Association::class, 'association_id');
    }

    public function typePiece()
    {
        return $this->belongsTo(TypePieceIdentite::class, 'type_piece_identite_id');
    }

    public function verifier()
    {
        return $this->belongsTo(Users::class, 'verified_by');
    }
}
