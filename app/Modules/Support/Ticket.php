<?php

namespace App\Modules\Support;

use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    protected $table = 'support_tickets';

    protected $fillable = ['public_id', 'brand_id', 'user_id', 'topic', 'subject', 'body', 'reply', 'status', 'staff_user_id'];

    protected $hidden = ['id', 'brand_id', 'user_id', 'staff_user_id'];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['subject' => 'encrypted', 'body' => 'encrypted', 'reply' => 'encrypted'];
    }
}
