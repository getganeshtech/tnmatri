<?php

namespace App\Modules\Support;

use Illuminate\Database\Eloquent\Model;

class TicketMessage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['sender', 'body', 'created_at'];

    protected $hidden = ['id', 'ticket_id'];

    protected $casts = ['body' => 'encrypted'];
}
