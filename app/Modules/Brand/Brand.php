<?php

namespace App\Modules\Brand;

use Illuminate\Database\Eloquent\Model;

class Brand extends Model
{
    protected $fillable = ['slug', 'name', 'active', 'mail_settings', 'otp_method'];

    protected $attributes = ['otp_method' => 'sms'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'mail_settings' => 'encrypted:array'];
    }
}
