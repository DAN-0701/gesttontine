<?php

namespace Modules\Administration\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    protected $table = 'notifications';

    protected $fillable = [
        'association_id',
        'user_id',
        'member_id',
        'type',
        'titre',
        'message',
        'cycle_id',
        'tour_id',
        'lue',
    ];

    protected $casts = [
        'lue' => 'boolean',
    ];
}
