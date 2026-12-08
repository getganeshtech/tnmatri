<?php

namespace App\Filament;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffActivity extends Model
{
    protected $table = 'audit_logs';

    public $timestamps = false;

    public function actor(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'staff_user_id');
    }
}
