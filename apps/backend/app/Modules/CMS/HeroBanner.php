<?php

namespace App\Modules\CMS;

use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

#[UsePolicy(HeroBannerPolicy::class)]
class HeroBanner extends Model
{
    use HasUlids;

    protected $fillable = ['brand_id', 'preset', 'image_path', 'title', 'description', 'position', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function uniqueIds(): array
    {
        return ['public_id'];
    }
}
