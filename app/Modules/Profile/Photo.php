<?php

namespace App\Modules\Profile;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Photo extends Model
{
    protected $table = 'profile_photos';

    protected $fillable = ['public_id', 'brand_id', 'user_id', 'path', 'visibility', 'status'];

    protected $hidden = ['id', 'brand_id', 'user_id', 'path'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    public function member(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    public function bytes(): string
    {
        $data = Storage::disk('local')->get($this->path);
        abort_unless(is_string($data), 404);

        return $data;
    }
}
