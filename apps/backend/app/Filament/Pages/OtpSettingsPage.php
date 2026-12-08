<?php

namespace App\Filament\Pages;

use App\Modules\Brand\Brand;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Forms\Components\Radio;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;

/**
 * @property-read Schema $form
 */
class OtpSettingsPage extends Page
{
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-key';

    protected static ?string $title = 'OTP settings';

    protected static ?string $navigationLabel = 'OTP settings';

    protected static string | \UnitEnum | null $navigationGroup = 'Administration';

    public ?array $data = [];

    private function brand(): Brand
    {
        return Brand::query()->whereKey(Filament::auth()->user()?->brand_id)->firstOrFail();
    }

    #[Unexposed]
    public function mount(): void
    {
        $this->form->fill(['otp_method' => $this->brand()->otp_method ?? 'sms']);
    }

    #[Unexposed]
    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Radio::make('otp_method')->label('Registration code delivery')->options([
                'sms' => 'SMS',
                'email' => 'Email',
                'both' => 'Both SMS and email',
            ])->columns(3)->default('sms')->required()->helperText(
                'Choose how the six-digit registration code is delivered to new members.'),
        ]);
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([$this->getSaveAction()])->key('otp-settings-actions'),
                ]),
        ]);
    }

    private function getSaveAction(): Action
    {
        return Action::make('save')->label('Save settings')->submit('save')->keyBindings(['mod+s']);
    }

    #[Exposed]
    public function save(): void
    {
        $data = $this->form->getState();
        $method = in_array($data['otp_method'] ?? 'sms', ['sms', 'email', 'both'], true) ? $data['otp_method'] : 'sms';
        $this->brand()->forceFill(['otp_method' => $method])->save();

        Notification::make()->title('OTP settings saved')->success()
            ->body($method === 'both' ? 'Registration codes are now sent by SMS and email.' : "Registration codes are now sent by {$method}.")->send();
    }
}
