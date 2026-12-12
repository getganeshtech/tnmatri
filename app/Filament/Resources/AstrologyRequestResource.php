<?php

namespace App\Filament\Resources;

use App\Filament\Pages\MailSettingsPage;
use App\Filament\Resources\AstrologyRequestResource\Pages\ListRequests;
use App\Modules\Brand\Brand;
use App\Modules\Matchmaking\AstrologyRequest;
use App\Modules\Notification\SiteEmails;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AstrologyRequestResource extends Resource
{
    protected static ?string $model = AstrologyRequest::class;
    protected static ?string $navigationLabel = 'Astrology requests';
    protected static string|\UnitEnum|null $navigationGroup = 'Client services';

    public static function canViewAny(): bool
    {
        return MailSettingsPage::canAccess();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereRelation('order', 'brand_id', Filament::auth()->user()?->brand_id ?? 0)->with('order');
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            \Filament\Tables\Columns\TextColumn::make('serial')->label('Sl. no.')->rowIndex(),
            TextColumn::make('reference')->state(fn (AstrologyRequest $record) => $record->order->requestNumber()),
            TextColumn::make('order.status')->label('Payment')->badge(),
            TextColumn::make('report_status')->label('Report')->state(fn (AstrologyRequest $record) => filled($record->report) ? 'Ready' : 'Pending'),
            TextColumn::make('created_at')->dateTime(timezone: 'Asia/Kolkata'),
        ])->headerActions([
            Action::make('price')->label('Configure request fee')
                ->fillForm(fn () => ['fee' => (int) Brand::findOrFail(Filament::auth()->user()->brand_id)->astrology_fee_minor / 100])
                ->schema([TextInput::make('fee')->label('Fee in rupees (0 to disable)')->integer()->required()->minValue(0)->maxValue(100000)])
                ->action(function (array $data): void {
                    abort_unless(self::canViewAny(), 403);
                    Brand::findOrFail(Filament::auth()->user()->brand_id)->forceFill(['astrology_fee_minor' => $data['fee'] * 100])->save();
                }),
        ])->recordActions([
            Action::make('report')->label('Prepare report')->visible(fn (AstrologyRequest $record) => $record->order->status === 'paid')
                ->modalDescription(fn (AstrologyRequest $record) => implode(' · ', self::paid($record)->birth_details))
                ->fillForm(fn (AstrologyRequest $record) => ['report' => self::paid($record)->report])
                ->schema([Textarea::make('report')->required()->maxLength(16000)->rows(10)])
                ->action(function (AstrologyRequest $record, array $data): void {
                    \Illuminate\Support\Facades\DB::transaction(function () use ($record, $data): void {
                        $item = self::paid($record, true);
                        $first = blank($item->report);
                        $item->update(['report' => $data['report']]);
                        if ($first) {
                            app(SiteEmails::class)->member($item->order->user_id, 'Your astrology report is ready', 'Sign in to read your report.', 'Read my report', '/astrology');
                        }
                    });
                }),
        ]);
    }

    private static function paid(AstrologyRequest $record, bool $lock = false): AstrologyRequest
    {
        abort_unless(self::canViewAny(), 403);
        $query = self::getEloquentQuery()->whereRelation('order', 'status', 'paid');

        return ($lock ? $query->lockForUpdate() : $query)->findOrFail($record->id);
    }

    public static function getPages(): array
    {
        return ['index' => ListRequests::route('/')];
    }
}
