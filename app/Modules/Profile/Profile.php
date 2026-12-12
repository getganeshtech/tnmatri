<?php

namespace App\Modules\Profile;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use OverflowException;

class Profile extends Model
{
    public const STAFF_LOCKED = ['blocked', 'deleted'];

    protected $fillable = [
        'public_id', 'user_id', 'brand_id', 'status', 'answers', 'next_step', 'discoverable',
        'display_name', 'city', 'gender', 'marriage_status', 'education', 'occupation', 'date_of_birth', 'submitted_at', 'contact_sharing',
    ];

    protected $attributes = ['status' => 'draft', 'next_step' => 1];

    protected static function booted(): void
    {
        static::saving(function (self $profile): void {
            if ($profile->isDirty(['status', 'discoverable'])) {
                $profile->discoverable_since = $profile->status === 'approved' && $profile->discoverable ? now() : null;
                if ($profile->discoverable_since === null) {
                    $profile->search_listing_opted_in_at = null;
                    $profile->public_details_enabled = false;
                    $profile->public_community_enabled = false;
                }
            }
        });

        static::created(function (self $profile): void {
            $profile->profile_code = self::referenceFor($profile->id);
            $profile->saveQuietly();
        });
    }

    public static function referenceFor(int $id): string
    {
        if ($id > 100000000) {
            throw new OverflowException('The eight-digit profile code space is full.');
        }

        // The multiplier is coprime to 100 million, giving each row a distinct eight-digit code.
        return sprintf('TN-MAT-%08d', ($id * 7919 + 43826099) % 100000000);
    }

    public function scopeByReference(Builder $query, string $reference): Builder
    {
        return preg_match('/\ATN-MAT-[0-9]{8}\z/i', $reference)
            ? $query->where('profiles.profile_code', strtoupper($reference))
            : $query->where('profiles.public_id', $reference);
    }

    protected $hidden = ['answers', 'date_of_birth', 'user_id', 'search_listing_opted_in_at', 'public_details_enabled', 'public_community_enabled'];

    protected function casts(): array
    {
        return [
            'answers' => 'encrypted:array',
            'date_of_birth' => 'date',
            'discoverable' => 'boolean',
            'public_details_enabled' => 'boolean',
            'public_community_enabled' => 'boolean',
            'share_visits' => 'boolean',
            'contact_sharing' => 'boolean',
            'next_step' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function previewPhoto(): HasOne
    {
        return $this->hasOne(Photo::class, 'user_id', 'user_id')->ofMany(
            ['is_primary' => 'max', 'id' => 'min'], fn ($query) => $query->where('visibility', 'members')->where('status', 'approved')
        );
    }
}
