<?php

namespace App\Filament\Pages;

use App\Filament\StaffUser;
use App\Modules\Subscription\Plans;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use App\Modules\Payment\CatalogPackage;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class PlanPackage extends Page implements HasTable
{
    use InteractsWithTable;

    private const HOURS_PER_DAY = 24;

    protected static ?string $title = 'Plan Package';
    protected static string|\UnitEnum|null $navigationGroup = 'Sales';
    protected string $view = 'filament.pages.package-catalog';

    public static function canAccess(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows('brand_admin', 'finance');
    }

    public function packages(): array
    {
        return Plans::catalog(Filament::auth()->user()->brand_id);
    }

    public function isBooster(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        $booster = $this->isBooster();

        return $table->records(function (?string $search): array {
            $rows = collect($this->packages())->keyBy('slug');

            return $rows->filter(fn (array $row) => blank($search) || str_contains(mb_strtolower($row['name'].' '.$row['slug']), mb_strtolower($search)))->all();
        })->searchable()->striped()->paginated(false)->columns([
            TextColumn::make('serial')->label('Sl. no.')->rowIndex(),
            TextColumn::make('name')->label('Package'),
            TextColumn::make('amount_minor')->label('Price')->money('INR', divideBy: 100),
            TextColumn::make('duration_hours')->label($booster ? 'Duration' : 'No. of days')
                ->formatStateUsing(fn ($state) => $booster ? $state.' hours' : round($state / self::HOURS_PER_DAY, 6))
                ->placeholder('No expiry'),
            TextColumn::make('description')->wrap()->visible($booster),
            TextColumn::make('contact_credits')->visible(! $booster)->placeholder('—'),
            TextColumn::make('boost_credits')->label('Included boosts')->visible(! $booster),
            TextColumn::make('availability')->badge()->state(fn (array $record) => ($record['available'] ?? true) ? 'Available' : 'Unavailable')
                ->color(fn (string $state) => $state === 'Available' ? 'success' : 'gray'),
        ])->recordActions([
            Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')
                ->visible(fn (array $record) => $this->canAdd() && $record['slug'] !== 'free')
                ->fillForm(fn (array $record) => array_replace($record, [
                    'price' => $record['amount_minor'] / 100,
                    'available' => $record['available'] ?? true,
                    'contact_credits' => $record['contact_credits'] ?? 0,
                    'duration_days' => round($record['duration_hours'] / self::HOURS_PER_DAY, 6),
                ]))
                ->schema($this->packageFields(false))
                ->action(fn (array $record, array $data) => $this->updatePackage($record, $data)),
            Action::make('delete')->label('Delete')->icon('heroicon-o-trash')->color('danger')
                ->visible(fn (array $record) => $this->canAdd() && $record['slug'] !== 'free')
                ->requiresConfirmation()->modalDescription('Remove this package from future purchases. Existing orders and activations are retained.')
                ->action(fn (array $record) => $this->updatePackage($record, ['archived_at' => now()])),
        ])->recordActionsColumnLabel('Actions');
    }

    private function packageFields(bool $includeCode): array
    {
        return [
            TextInput::make('name')->required()->maxLength(100),
            ...($includeCode ? [TextInput::make('slug')->label('Package code')->required()->maxLength(40)->regex('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/')] : []),
            TextInput::make('price')->label('Price (₹)')->required()->numeric()->minValue(1)->maxValue(100000)->step(0.01),
            $this->isBooster()
                ? TextInput::make('duration_hours')->label('Duration (hours)')->required()->integer()->minValue(1)->maxValue(8760)
                : TextInput::make('duration_days')->label('No. of days')->required()->numeric()->step('any')->minValue(0.041666)->maxValue(365)
                    ->helperText('Fractional days are rounded to the nearest hour.'),
            ...($this->isBooster() ? [TextInput::make('description')->required()->maxLength(255)] : [
                TextInput::make('contact_credits')->integer()->required()->default(0)->minValue(0)->maxValue(1000),
                TextInput::make('boost_credits')->label('Included boosts')->integer()->required()->default(0)->minValue(0)->maxValue(100),
            ]),
            Toggle::make('available')->label('Make available to members')->default(true),
        ];
    }

    private function updatePackage(array $record, array $data): void
    {
        abort_unless($this->canAdd() && $record['slug'] !== 'free', 403);
        $current = collect($this->packages())->firstWhere('slug', $record['slug']);
        abort_unless($current, 404);
        if (isset($data['price'])) {
            $data['amount_minor'] = (int) round($data['price'] * 100);
            unset($data['price']);
        }
        if (isset($data['duration_days'])) {
            $data['duration_hours'] = (int) round($data['duration_days'] * self::HOURS_PER_DAY);
            unset($data['duration_days']);
        }
        $values = array_replace(['available' => true, 'contact_credits' => 0, 'boost_credits' => 0], $current, $data);
        $values['contact_credits'] ??= 0;
        CatalogPackage::unguarded(fn () => CatalogPackage::updateOrCreate([
            'brand_id' => Filament::auth()->user()->brand_id,
            'kind' => $this->isBooster() ? 'boost' : 'membership',
            'slug' => $record['slug'],
        ], $values));
        $this->flushCachedTableRecords();
        Notification::make()->title(isset($data['archived_at']) ? 'Package deleted' : 'Package updated')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        $booster = $this->isBooster();

        return [Action::make('add')->label('Add new')->icon('heroicon-o-plus')->visible(fn () => $this->canAdd())
            ->schema($this->packageFields(true))->action(function (array $data) use ($booster): void {
                abort_unless($this->canAdd(), 403);
                if (collect($this->packages())->contains('slug', $data['slug'])) {
                    throw ValidationException::withMessages(['slug' => 'This package code is already in use.']);
                }
                try {
                    CatalogPackage::create([
                        'brand_id' => Filament::auth()->user()->brand_id, 'kind' => $booster ? 'boost' : 'membership',
                        'name' => $data['name'], 'slug' => $data['slug'], 'amount_minor' => (int) round($data['price'] * 100),
                        'duration_hours' => $booster ? $data['duration_hours'] : (int) round($data['duration_days'] * self::HOURS_PER_DAY),
                        'description' => $booster ? $data['description'] : null,
                        'contact_credits' => $booster ? 0 : $data['contact_credits'], 'boost_credits' => $booster ? 0 : $data['boost_credits'],
                        'available' => $data['available'],
                    ]);
                } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                    throw ValidationException::withMessages(['slug' => 'This package code is already in use.']);
                }
                $this->flushCachedTableRecords();
                Notification::make()->title('Package added')->success()->send();
            }), Action::make('payment-requests')->label('Offline payment requests')->color('gray')
            ->url(fn () => \App\Filament\Resources\ManualPaymentRequestResource::getUrl('index', [
                'filters' => ['kind' => ['value' => $booster ? 'boost' : 'membership']],
            ]))];
    }

    private function canAdd(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows('brand_admin');
    }
}
