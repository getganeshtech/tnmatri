<?php

namespace App\Filament;

use App\Modules\Brand\Brand;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use SensitiveParameter;

class StaffUser extends Authenticatable implements FilamentUser, HasAppAuthentication
{
    protected $fillable = ['brand_id', 'name', 'email', 'password', 'role', 'active'];

    protected $attributes = ['active' => true, 'role' => 'moderator'];

    protected $hidden = ['password', 'app_authentication_secret', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'app_authentication_secret' => 'encrypted',
            'active' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'moderation'
            && $this->active
            && in_array($this->role, ['moderator', 'finance', 'support', 'brand_admin', 'relationship_manager'], true)
            && Brand::query()->whereKey($this->brand_id)->where('active', true)->exists();
    }

    public function allows(string ...$roles): bool
    {
        return $this->active && in_array($this->role, $roles, true);
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }
}
