<?php

namespace App\Modules\Authentication;

use Illuminate\Database\Eloquent\Model;

class RegistrationCode extends Model
{
    protected $table = 'otp_requests';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'brand_id', 'email', 'digest', 'sms_digest', 'sms_proof_digest', 'attempts', 'expires_at', 'consumed_at', 'registration_details', 'channel'];

    protected $hidden = ['digest', 'sms_digest', 'sms_proof_digest', 'registration_details'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'consumed_at' => 'datetime', 'registration_details' => 'encrypted:array'];
    }

    public static function digest(string $id, string $code): string
    {
        return hash_hmac('sha256', $id.':'.$code, config('app.key'));
    }
}
