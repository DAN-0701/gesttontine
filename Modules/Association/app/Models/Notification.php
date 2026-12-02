<?php

namespace Modules\Association\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToAssociation;
use App\Models\User;
use Modules\Members\Models\members as Member;

class Notification extends Model
{
    use BelongsToAssociation;

    protected $table = 'notifications_app';

    protected $fillable = [
        'association_id',
        'user_id',
        'member_id',
        'type',
        'titre',
        'message',
        'statut',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function member()
    {
        return $this->belongsTo(Member::class, 'member_id');
    }
}
