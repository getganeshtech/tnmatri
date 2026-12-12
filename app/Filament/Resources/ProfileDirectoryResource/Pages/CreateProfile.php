<?php

namespace App\Filament\Resources\ProfileDirectoryResource\Pages;

use App\Filament\Resources\ProfileDirectoryResource;
use App\Modules\Boost\BoostCatalog;
use App\Modules\Payment\ManualPaymentRequests;
use App\Modules\Profile\Photos;
use App\Modules\Profile\StaffProfileCreation;
use App\Modules\Subscription\Plans;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateProfile extends CreateRecord
{
    protected static string $resource = ProfileDirectoryResource::class;

    protected static ?string $title = 'New Profile';

    protected static bool $canCreateAnother = false;

    public function form(Schema $schema): Schema
    {
        $profileFields = ProfileDirectoryResource::form(Schema::make($this))->getComponents();
        return $schema->components([
            Section::make('Member account')->description('Staff-created accounts can sign in with their initial password. Mobile and email stay unverified until the member verifies them.')
                ->columns(2)->schema([
                    TextInput::make('email')->label('Email address')->email()->required()->maxLength(190),
                    TextInput::make('mobile')->label('Mobile number')->tel()->required()->maxLength(24),
                    TextInput::make('password')->label('Initial password')->password()->required()->minLength(12)->maxLength(72)->autocomplete('new-password'),
                    Checkbox::make('consent')->label('The member authorized me to create this account and use the supplied details and photos.')->accepted()->columnSpanFull(),
                ]),
            ...$profileFields,
            Section::make('Addresses and photos')->columns(2)->schema([
                Textarea::make('permanent_address')->maxLength(180),
                Textarea::make('residential_address')->label('Current address')->maxLength(180),
                FileUpload::make('photos')->label('Profile photos')->image()->multiple()->maxFiles(Photos::MAX_PHOTOS)->maxSize(4096)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->storeFiles(false)
                    ->helperText('Up to eight photos, 4 MB each. Photos enter the photo review queue.')->columnSpanFull(),
            ]),
            Section::make('Profile and package activation')->columns(2)->schema([
                Toggle::make('activate')->label('Approve and activate now')->live(),
                Toggle::make('discoverable')->label('Show in discovery')->visible(fn (Get $get) => (bool) $get('activate')),
                Select::make('package')->label('Activate a paid package')->options(fn () => $this->packageOptions())
                    ->visible(fn (Get $get) => (bool) $get('activate'))->live(),
                Select::make('payment_mode')->options(ManualPaymentRequests::MODES)->visible(fn (Get $get) => filled($get('package')))->required(),
                TextInput::make('reference')->label('Payment reference')->maxLength(80)->visible(fn (Get $get) => filled($get('package')))->required(),
                TextInput::make('transaction_number')->label('Transaction or receipt number')->maxLength(80)->visible(fn (Get $get) => filled($get('package')))->required(),
                DatePicker::make('transaction_date')->label('Payment date')->maxDate(now('Asia/Kolkata'))->visible(fn (Get $get) => filled($get('package')))->required(),
            ]),
        ]);
    }

    private function packageOptions(): array
    {
        $brand = Filament::auth()->user()->brand_id;
        $options = [];
        foreach (['membership' => ['Membership', Plans::catalog($brand)], 'boost' => ['Booster', BoostCatalog::packages($brand)]] as $kind => [$label, $packages]) {
            foreach ($packages as $package) {
                if ($package['amount_minor'] > 0 && ($package['available'] ?? true)) {
                    $options[$label][$kind.':'.$package['slug']] = $package['name'].' · ₹'.number_format($package['amount_minor'] / 100, 2);
                }
            }
        }

        return $options;
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(StaffProfileCreation::class)->create(Filament::auth()->user(), $data);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(fn ($messages, $field) => ['data.'.$field => $messages])->all());
        }
    }

    protected function getRedirectUrl(): string
    {
        return ProfileDirectoryResource::getUrl('view', ['record' => $this->record->profile_code]);
    }
}
