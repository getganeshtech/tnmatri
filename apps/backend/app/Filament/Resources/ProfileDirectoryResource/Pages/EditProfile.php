<?php

namespace App\Filament\Resources\ProfileDirectoryResource\Pages;

use App\Filament\Resources\ProfileDirectoryResource;
use App\Modules\Profile\Moderation;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditProfile extends EditRecord
{
    protected static string $resource = ProfileDirectoryResource::class;

    public function getSubheading(): ?string
    {
        return 'Full profile editor · ' . ($this->getRecord()?->profile_code ?? '');
    }

    public function getTitle(): string
    {
        return 'Edit profile';
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $answers = $this->getRecord()->answers ?? [];
        foreach (Moderation::EDITABLE_ANSWER_FIELDS as $field => $step) {
            if (blank($data[$field] ?? null)) {
                $data[$field] = $answers[$step][$field] ?? null;
            }
        }

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        app(Moderation::class)->editFull(Filament::auth()->user(), $record->id, $data);

        return $record->refresh();
    }

    protected function getSavedNotification(): ?\Filament\Notifications\Notification
    {
        return \Filament\Notifications\Notification::make()
            ->title('Profile updated')
            ->body('The member’s review status was reset for staff re-check.')
            ->success();
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->record->profile_code]) ?? $this->getResource()::getUrl('index');
    }
}
