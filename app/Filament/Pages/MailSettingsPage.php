<?php

namespace App\Filament\Pages;

use App\Modules\Brand\Brand;
use App\Modules\CMS\MailSettings;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Throwable;

/**
 * @property-read Schema $form
 */
class MailSettingsPage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected static ?string $title = 'SMTP settings';

    protected static ?string $navigationLabel = 'SMTP settings';

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    public ?array $data = [];

    private function mail(): MailSettings
    {
        return app(MailSettings::class);
    }

    #[Unexposed]
    public function mount(): void
    {
        $this->form->fill($this->mail()->current($this->brand()));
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
            Toggle::make('enabled')->label('Use this SMTP for sending email')->helperText(
                'When off, the app falls back to the framework default (log) mailer.'),
            TextInput::make('host')->label('SMTP host')
                ->required()->default('smtp.hostinger.com')->helperText('Hostinger SMTP is smtp.hostinger.com.'),
            TextInput::make('port')->label('Port')->default(587)->numeric()->required()
                ->helperText('587 for STARTTLS, 465 for SSL.'),
            Select::make('scheme')->label('Encryption')->options(['smtp' => 'STARTTLS (port 587)', 'smtps' => 'SSL (port 465)'])
                ->default('smtp')->required(),
            TextInput::make('username')->label('SMTP email / user')->default('support@tnmatri.com'),
            TextInput::make('password')->label('SMTP password')->password()->revealable()
                ->helperText('Enter a new password to change it. Leave blank to keep the saved password.'),
            TextInput::make('from_address')->label('From address')->default('support@tnmatri.com'),
            TextInput::make('from_name')->label('From name')->default(fn () => $this->brand()->name),
        ])->columns(2);
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        $this->getSaveAction(),
                        $this->getTestAction(),
                    ])->key('mail-settings-actions'),
                ]),
        ]);
    }

    private function getSaveAction(): Action
    {
        return Action::make('save')->label('Save settings')->submit('save')->keyBindings(['mod+s']);
    }

    private function getTestAction(): Action
    {
        return Action::make('test')->label('Send test email')->color('warning')->icon('heroicon-o-paper-airplane');
    }

    #[Exposed]
    public function save(): void
    {
        $data = $this->form->getState();
        $this->mail()->save($this->brand(), $data);

        Notification::make()->title('SMTP settings saved')->success()->send();
        $this->form->fill($this->mail()->current($this->brand()));
    }

    #[Exposed]
    public function test(): void
    {
        $data = $this->form->getState();
        // Persist first so the live SMTP config is in place, then send.
        $data['enabled'] = true;
        $this->mail()->save($this->brand(), $data);

        try {
            $to = $this->mail()->sendTestMail($this->brand(), $data['from_address'] ?? null);
            $settings = $this->brand()->mail_settings ?? [];
            $host = $settings['host'] ?? 'smtp.hostinger.com';
            $port = $settings['port'] ?? 587;
            Notification::make()->title('Test email sent')->success()
                ->body("A test message was delivered to {$to} via {$host}:{$port}.")->send();
        } catch (Throwable $exception) {
            Notification::make()->title('Test email failed')->danger()->body($exception->getMessage())->send();
        }
        $this->form->fill($this->mail()->current($this->brand()));
    }

    private function brand(): Brand
    {
        return Brand::query()->whereKey(Filament::auth()->user()?->brand_id)->firstOrFail();
    }
}
