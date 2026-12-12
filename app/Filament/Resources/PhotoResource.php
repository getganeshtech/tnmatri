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
use Filament\Tables\Columns\ImageColumn;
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

    public static function getNavigationBadge(): ?string
    {
        return static::canViewAny() ? (string) static::getEloquentQuery()->count() : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('brand_id', Filament::auth()->user()?->brand_id ?? 0)
            ->where('visibility', 'members')->where('status', 'pending')->with('member.profile')
            ->addSelect([
                'profile_photos.*',
                'membership_name' => DB::table('subscriptions as s')->join('orders as o', 'o.id', '=', 's.order_id')->select('o.product_name')
                    ->whereColumn('s.user_id', 'profile_photos.user_id')->whereColumn('o.brand_id', 'profile_photos.brand_id')
                    ->where('o.status', 'paid')->where('s.starts_at', '<=', now())->where('s.ends_at', '>', now())->latest('s.id')->limit(1),
                'boost_name' => DB::table('boost_orders as b')->join('orders as o', 'o.id', '=', 'b.order_id')->select('o.product_name')
                    ->whereColumn('b.user_id', 'profile_photos.user_id')->whereColumn('o.brand_id', 'profile_photos.brand_id')
                    ->where('o.status', 'paid')->where('b.starts_at', '<=', now())->where('b.ends_at', '>', now())->latest('b.id')->limit(1),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('serial')->label('Sl. no.')->rowIndex(),
            TextColumn::make('member.profile.profile_code')->label('Member ID')->searchable()->placeholder('Not assigned'),
            TextColumn::make('member.profile.display_name')->label('Name')->searchable()->placeholder('Not provided'),
            ImageColumn::make('preview')->label('Photo')->state(fn (Photo $record) => route('filament.moderation.review-photo', $record->public_id))->imageSize(52),
            TextColumn::make('created_at')->dateTime(timezone: 'Asia/Kolkata')->sortable(),
            TextColumn::make('membership_name')->label('Package')->placeholder('Free'),
            TextColumn::make('boost_name')->label('Active boost')->placeholder('None'),
        ])->defaultSort('created_at')->recordActions([
            Action::make('view-image')->label('View image')->modalDescription(self::preview(...))->modalSubmitAction(false)->modalCancelActionLabel('Close'),
            self::decision('approved', 'Approve', 'success'),
            self::decision('rejected', 'Reject', 'warning'),
        ])->emptyStateHeading('No photos awaiting review');
    }

    private static function decision(string $status, string $label, string $color): Action
    {
        return Action::make($status)->label($label)->color($color)->requiresConfirmation()
            ->modalDescription(self::preview(...))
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

    private static function preview(Photo $record): HtmlString
    {
        abort_unless(self::canViewAny(), 403);
        $photo = self::getEloquentQuery()->findOrFail($record->id);

        return new HtmlString('<img alt="Photo submitted for review" style="max-height:380px;max-width:100%" src="data:image/jpeg;base64,'.base64_encode($photo->bytes()).'">');
    }

    public static function getPages(): array
    {
        return ['index' => ReviewPhotos::route('/')];
    }
}
