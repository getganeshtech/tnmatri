<div @class(['staff-login', 'staff-login-verification' => filled($this->userUndertakingMultiFactorAuthentication)])>
    @include('filament.staff-login-brand')
    <x-filament-panels::page.simple>
        {{ $this->content }}
    </x-filament-panels::page.simple>
</div>
