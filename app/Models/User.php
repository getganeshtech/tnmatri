<?php

namespace App\Models;

use App\Modules\Profile\Profile;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;

    protected $fillable = ['brand_id', 'email', 'password', 'email_verified_at', 'mobile', 'mobile_verified_at', 'last_active_at'];

    protected $hidden = ['password', 'remember_token', 'mobile', 'staff_provisioned'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'mobile' => 'encrypted', 'mobile_verified_at' => 'datetime', 'last_active_at' => 'datetime', 'staff_provisioned' => 'boolean'];
    }

    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }
}
