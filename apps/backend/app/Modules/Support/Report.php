<?php

namespace App\Modules\Support;

use App\Modules\Profile\Profile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Report extends Model
{
    protected $fillable = ['outcome', 'status', 'staff_user_id'];

    protected function casts(): array
    {
        return ['details' => 'encrypted', 'outcome' => 'encrypted'];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'subject_id');
    }
}
