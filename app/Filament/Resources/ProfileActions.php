<?php

namespace App\Filament\Resources;

use App\Filament\StaffUser;
use App\Modules\Profile\Moderation;
use App\Modules\Profile\Profile;
use App\Modules\Profile\StaffMemberPreview;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;

class ProfileActions
{
    public static function menu(bool $reviewQueue = false): ActionGroup
    {
        $actions = [
            Action::make('edit')->label('Edit profile')->icon('heroicon-o-pencil-square')
                ->visible(fn (Profile $record) => $record->status !== 'deleted')
                ->url(fn (Profile $record) => ProfileDirectoryResource::getUrl('edit', ['record' => $record->profile_code])),
            self::restriction('blocked', 'Block profile', 'Sign out this member and prevent them from signing in until the block is lifted.'),
            self::restriction('suspended', 'Suspend profile', 'Pause discovery and matchmaking. The member can still sign in and contact support.'),
            self::restriction('deleted', 'Delete profile', 'Remove this profile from member access and discovery. A brand admin can restore it from the directory.'),
            self::restore('blocked', 'Unblock profile'),
            self::restore('suspended', 'Lift suspension'),
            self::restore('deleted', 'Restore deleted profile'),
        ];

        if ($reviewQueue) {
            $actions = [...self::reviewActions(includeReview: false), ...$actions];
        }

        $view = Action::make('view')->label('View full profile')->icon('heroicon-o-eye')
            ->url(fn (Profile $record) => ProfileDirectoryResource::getUrl('view', ['record' => $record->profile_code]));

        return ActionGroup::make([$view, ...$actions])->label('Actions')->button()->color('gray');
    }

    public static function openMemberAccount(): Action
    {
        return Action::make('openMemberAccount')->label('Open member account')->icon('heroicon-o-arrow-top-right-on-square')
            ->color('gray')->requiresConfirmation()->modalHeading('Open this member account?')
            ->modalDescription('A 20-minute session will open as this member. Staff access start and end are recorded. Changes you make will affect their account. Use “Return to admin” to exit.')
            ->modalSubmitActionLabel('Open member account')
            ->visible(fn (Profile $record) => self::isBrandAdmin() && $record->status !== 'deleted')
            ->action(function (Profile $record, Request $request): RedirectResponse {
                $staff = Filament::auth()->user();
                abort_unless($staff instanceof StaffUser && $staff->allows('brand_admin'), 403);

                return app(StaffMemberPreview::class)->start($staff, $record, $request);
            });
    }

    public static function reviewActions(bool $includeReview = true): array
    {
        return [
            ...($includeReview ? [self::review()] : []),
            self::decision('approved', 'Approve profile', 'success'),
            self::decision('rejected', 'Return to member', 'warning'),
        ];
    }

    private static function review(): Action
    {
        return Action::make('review')->label('Mark reviewed')->icon('heroicon-o-clipboard-document-check')->requiresConfirmation()
            ->modalDescription('Confirm you have checked the submitted profile details.')
            ->visible(fn (Profile $record) => $record->status === 'pending' && $record->reviewed_at === null)
            ->action(function (Profile $record): void {
                app(Moderation::class)->review(Filament::auth()->user(), $record->id);
                $record->refresh();
                self::notice('Profile marked reviewed');
            });
    }

    private static function decision(string $status, string $label, string $color): Action
    {
        return Action::make($status)->label($label)->color($color)->requiresConfirmation()
            ->visible(fn (Profile $record) => $record->status === 'pending' && ($status !== 'approved' || $record->reviewed_at !== null))
            ->action(function (Profile $record) use ($status): void {
                app(Moderation::class)->decide(Filament::auth()->user(), $record->id, $status);
                $record->refresh();
                self::notice('Review saved');
            });
    }

    private static function restriction(string $status, string $label, string $description): Action
    {
        return Action::make($status)->label($label)->color($status === 'suspended' ? 'warning' : 'danger')
            ->visible(fn (Profile $record): bool => $status === 'deleted'
                ? self::isBrandAdmin() && $record->status !== 'deleted'
                : ! in_array($record->status, ['blocked', 'suspended', 'deleted'], true))
            ->requiresConfirmation()->modalDescription($description)
            ->action(function (Profile $record) use ($status): void {
                app(Moderation::class)->restrict(Filament::auth()->user(), $record->id, $status);
                self::notice('Profile '.$status);
            });
    }

    private static function restore(string $status, string $label): Action
    {
        return Action::make('restore_'.$status)->label($label)->color('success')->requiresConfirmation()
            ->visible(fn (Profile $record): bool => $record->status === $status && ($status === 'deleted'
                ? self::isBrandAdmin() && filled($record->deleted_from)
                : filled($record->restricted_from)))
            ->action(function (Profile $record) use ($status): void {
                app(Moderation::class)->restore(Filament::auth()->user(), $record->id, $status === 'deleted');
                self::notice('Profile restored');
            });
    }

    private static function isBrandAdmin(): bool
    {
        $staff = Filament::auth()->user();

        return $staff instanceof StaffUser && $staff->allows('brand_admin');
    }

    private static function notice(string $title): void
    {
        Notification::make()->title($title)->success()->send();
    }
}
