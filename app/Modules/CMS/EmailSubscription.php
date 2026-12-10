<?php

namespace App\Modules\CMS;

use Illuminate\Database\Eloquent\Model;

class EmailSubscription extends Model
{
    protected $table = 'email_subscriptions';
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = 'email';
    protected $keyType = 'string';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['subscribed_at' => 'datetime'];
    }
}
