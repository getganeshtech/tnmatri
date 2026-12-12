<?php

namespace App\Filament\Resources;

use App\Filament\Pages\MailSettingsPage;
use App\Filament\Resources\MailChannelResource\Pages\ListMailChannels;
use App\Modules\CMS\MailChannel;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MailChannelResource extends Resource
{
    protected static ?string $model = MailChannel::class;
    protected static ?string $navigationLabel = 'Email delivery';
    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    public static function canViewAny(): bool
    {
        return MailSettingsPage::canAccess();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('brand_id', Filament::auth()->user()?->brand_id ?? 0)
            ->addSelect(['extra_categories' => DB::table('mail_channel_categories')->selectRaw('GROUP_CONCAT(category)')
                ->whereColumn('mail_channel_id', 'mail_channels.id')]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            \Filament\Tables\Columns\TextColumn::make('serial')->label('Sl. no.')->rowIndex(),
            TextColumn::make('name')->searchable(),
            TextColumn::make('transport')->badge()->formatStateUsing(fn ($state) => $state === 'smtp' ? 'SMTP' : 'Resend API'),
            TextColumn::make('categories')->label('Email templates')->state(fn (MailChannel $record) => implode(', ', array_map(
                fn ($category) => MailChannel::CATEGORIES[$category], self::categories($record),
            )))->wrap(),
            TextColumn::make('from_address')->label('Sender'),
            TextColumn::make('enabled')->badge()->formatStateUsing(fn ($state) => $state ? 'Active' : 'Disabled'),
        ])->headerActions([
            self::editAction(false),
            Action::make('legacy')->label('Existing default SMTP')->url(fn () => MailSettingsPage::getUrl()),
        ])->recordActions([
            self::editAction(true),
            Action::make('test')->label('Send test email')->schema([TextInput::make('recipient')->label('Test recipient email')->email()->required()->maxLength(190)])
                ->action(function (MailChannel $record, array $data): void {
                    abort_unless(self::canViewAny(), 403);
                    $channel = self::getEloquentQuery()->findOrFail($record->id);
                    if (RateLimiter::hit('mail-channel-test:'.Filament::auth()->id(), 60) > 5) {
                        Notification::make()->title('Wait before sending another test')->warning()->send();

                        return;
                    }
                    try {
                        $channel->deliver($data['recipient'], 'Tamizhan Matrimony delivery test', '<p>Your email channel accepted this test.</p>', 'Your email channel accepted this test.');
                        Notification::make()->title('Test accepted by the email provider')->body('Check the recipient inbox or spam folder.')->success()->send();
                    } catch (\Throwable) {
                        Notification::make()->title('Test email failed')->body('Check the sender, credentials and connection settings.')->danger()->send();
                    }
                }),
            Action::make('delete')->label('Delete')->color('danger')->requiresConfirmation()->action(function (MailChannel $record): void {
                abort_unless(self::canViewAny(), 403);
                self::getEloquentQuery()->findOrFail($record->id)->delete();
            }),
        ]);
    }

    private static function editAction(bool $editing): Action
    {
        $action = Action::make($editing ? 'edit' : 'add')->label($editing ? 'Edit' : 'Add SMTP or Resend')->schema([
            TextInput::make('name')->required()->maxLength(100),
            Select::make('transport')->options(['smtp' => 'SMTP', 'resend' => 'Resend API'])->required()->live(),
            Select::make('categories')->label('Email templates')->options(MailChannel::CATEGORIES)->multiple()->required(),
            TextInput::make('from_address')->email()->required()->maxLength(190),
            TextInput::make('host')->label('SMTP host')->maxLength(190)->visible(fn (Get $get) => $get('transport') === 'smtp')->required(),
            Select::make('port')->options([465 => '465 · TLS', 587 => '587 · STARTTLS'])->visible(fn (Get $get) => $get('transport') === 'smtp')->required(),
            TextInput::make('username')->maxLength(190)->visible(fn (Get $get) => $get('transport') === 'smtp')->required(),
            TextInput::make('secret')->label('SMTP password or Resend API key')->password()->maxLength(500)->required(! $editing),
            Toggle::make('enabled')->label('Use for these templates'),
        ])->action(function (array $data, ?MailChannel $record = null): void {
            abort_unless(self::canViewAny(), 403);
            $brand = Filament::auth()->user()->brand_id;
            $channel = $record ? self::getEloquentQuery()->findOrFail($record->id) : new MailChannel;
            $sameTransport = $channel->transport === $data['transport'];
            $secret = filled($data['secret'] ?? null) ? $data['secret'] : ($sameTransport ? ($channel->credentials['secret'] ?? null) : null);
            $data['secret'] = $secret;
            $validated = validator($data, [
                'name' => 'required|string|max:100', 'transport' => 'required|in:smtp,resend',
                'categories' => 'required|array|min:1',
                'categories.*' => ['required', 'distinct', Rule::in(array_keys(MailChannel::CATEGORIES))],
                'from_address' => 'required|email:rfc|max:190', 'secret' => 'required|string|max:500',
                'host' => ['exclude_unless:transport,smtp', 'required', 'string', 'max:190', 'regex:/\A[a-zA-Z0-9.-]+\z/'],
                'port' => 'exclude_unless:transport,smtp|required|in:465,587', 'username' => 'exclude_unless:transport,smtp|required|string|max:190',
                'enabled' => 'boolean',
            ])->validate();
            $credentials = array_intersect_key($validated, array_flip(['host', 'port', 'username', 'secret']));
            $categories = $validated['categories'];
            unset($validated['categories']);
            $conflict = self::getEloquentQuery()->where('id', '!=', $channel->id ?? 0)->whereIn('category', $categories)->exists();
            try {
                if ($conflict) {
                    throw ValidationException::withMessages(['categories' => 'A selected template already has an email channel.']);
                }
                DB::transaction(function () use ($channel, $validated, $categories, $credentials, $brand): void {
                    $channel->fill(array_diff_key($validated, $credentials) + [
                        'brand_id' => $brand, 'credentials' => $credentials, 'category' => $categories[0],
                    ])->save();
                    DB::table('mail_channel_categories')->where('mail_channel_id', $channel->id)->delete();
                    DB::table('mail_channel_categories')->insert(array_map(fn ($category) => [
                        'mail_channel_id' => $channel->id, 'brand_id' => $brand, 'category' => $category,
                    ], $categories));
                });
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['categories' => 'A selected template already has an email channel.']);
            }
            Notification::make()->title('Email channel saved')->success()->send();
        });
        if ($editing) {
            $action->fillForm(fn (MailChannel $record) => $record->only(['name', 'transport', 'category', 'from_address', 'enabled'])
                + ['categories' => self::categories($record)]
                + array_intersect_key($record->credentials, array_flip(['host', 'port', 'username'])));
        }

        return $action;
    }

    private static function categories(MailChannel $record): array
    {
        return $record->extra_categories ? explode(',', $record->extra_categories) : [$record->category];
    }

    public static function getPages(): array
    {
        return ['index' => ListMailChannels::route('/')];
    }
}
