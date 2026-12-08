<?php

namespace App\Modules\CRM;

use App\Filament\StaffUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Lead extends Model
{
    protected $fillable = ['public_id', 'brand_id', 'user_id', 'assigned_to', 'status', 'consent_at'];

    public function manager(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'assigned_to');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
