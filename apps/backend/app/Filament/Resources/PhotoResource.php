<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PhotoResource\Pages\ReviewPhotos;
use App\Filament\StaffUser;
use App\Modules\Profile\Photo;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

class PhotoResource extends Resource
{
    protected static string|\UnitEnum|null $navigationGroup = 'Members & safety';

    protected static ?string $model = Photo::class;

    protected static ?string $navigationLabel = 'Photo review';

    public static function canViewAny(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows('moderator', 'brand_admin');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('brand_id', Filament::auth()->user()?->brand_id ?? 0)
            ->where('visibility', 'members')->where('status', 'pending');
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('public_id')->label('Photo')->searchable(),
            TextColumn::make('created_at')->dateTime(),
        ])->defaultSort('created_at')->recordActions([
            self::decision('approved', 'Inspect and approve', 'success'),
            self::decision('rejected', 'Inspect and reject', 'warning'),
        ])->emptyStateHeading('No photos awaiting review');
    }

    private static function decision(string $status, string $label, string $color): Action
    {
        return Action::make($status)->label($label)->color($color)->requiresConfirmation()
            ->modalDescription(function (Photo $record): HtmlString {
                abort_unless(self::canViewAny() && (int) $record->brand_id === (int) Filament::auth()->user()->brand_id
                    && $record->visibility === 'members' && $record->status === 'pending', 403);

                return new HtmlString('<img alt="Photo submitted for review" style="max-height:380px;max-width:100%" src="data:image/jpeg;base64,'.base64_encode($record->bytes()).'">');
            })
            ->action(function (Photo $record) use ($status): void {
                DB::transaction(function () use ($record, $status) {
                    $actor = StaffUser::query()->where('active', true)->whereIn('role', ['moderator', 'brand_admin'])
                        ->lockForUpdate()->find(Filament::auth()->id());
                    abort_unless($actor, 403);
                    $photo = Photo::where('brand_id', $actor->brand_id)->where('visibility', 'members')
                        ->where('status', 'pending')->lockForUpdate()->findOrFail($record->id);
                    $photo->update(['status' => $status]);
                    DB::table('audit_logs')->insert([
                        'brand_id' => $actor->brand_id, 'staff_user_id' => $actor->id, 'subject_public_id' => $photo->public_id,
                        'action' => 'photo.'.$status, 'created_at' => now(),
                    ]);
                }, 3);
                Notification::make()->title('Photo review saved')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ReviewPhotos::route('/')];
    }
}
