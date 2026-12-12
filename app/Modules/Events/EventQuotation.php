<?php

namespace App\Modules\Events;

use Illuminate\Database\Eloquent\Model;

class EventQuotation extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['amount_rupees', 'notes', 'created_at'];

    protected $casts = ['notes' => 'encrypted', 'amount_rupees' => 'integer'];
}
