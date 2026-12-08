<?php

namespace App\Filament\Pages;

use Filament\Auth\Pages\EditProfile;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

class EditStaffProfile extends EditProfile
{
    public static function getLabel(): string
    {
        return 'Profile & password';
    }

    protected function getPasswordFormComponent(): Component
    {
        return TextInput::make('password')
            ->label('New password')
            ->helperText('Use 14 to 72 printable ASCII characters. Your current password is required.')
            ->password()
            ->revealable(filament()->arePasswordsRevealable())
            ->rules(['nullable', 'regex:/\A[\x20-\x7E]{14,72}\z/'])
            ->showAllValidationMessages()
            ->autocomplete('new-password')
            ->dehydrated(fn (#[SensitiveParameter] $state): bool => filled($state))
            ->dehydrateStateUsing(fn (#[SensitiveParameter] $state): string => Hash::make($state))
            ->live(debounce: 500)
            ->same('passwordConfirmation');
    }
}
