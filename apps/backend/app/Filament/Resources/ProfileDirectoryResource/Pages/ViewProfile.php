<?php

namespace App\Filament\Resources\ProfileDirectoryResource\Pages;

use App\Filament\Resources\ProfileActions;
use App\Filament\Resources\ProfileDirectoryResource;
use App\Modules\Profile\Photo;
use App\Modules\Profile\Profile;
use Filament\Actions\Action;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection;

class ViewProfile extends ViewRecord
{
    protected static string $resource = ProfileDirectoryResource::class;

    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'profile-inspection'];
    }

    public function getBreadcrumbs(): array
    {
        return [ProfileDirectoryResource::getUrl() => 'Profile directory'];
    }

    public function getHeading(): string
    {
        $profile = $this->getRecord();

        return $profile->display_name ?? $profile->answers[1]['display_name'] ?? 'Member profile';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('printPreview')->label('A4 print view')->icon('heroicon-o-printer')->color('gray')
                ->url(ProfileDirectoryResource::getUrl('print', ['record' => $this->getRecord()->profile_code])),
            Action::make('downloadBiodata')->label('Download Biodata PDF')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->url(route('filament.moderation.biodata.download', ['code' => $this->getRecord()->profile_code])),
            Action::make('porutham')->label('10 Porutham')->color('gray')
                ->url(ProfileDirectoryResource::getUrl('porutham', ['record' => $this->getRecord()->profile_code])),
            ...ProfileActions::reviewActions(),
        ];
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Profile and review')->compact()->columnSpanFull()->extraAttributes(['class' => 'profile-review-summary'])
                ->columns(['default' => 2, 'md' => 5])->schema([
                self::detail('profile_code', 'Profile ID')->copyable(),
                self::detail('status', 'Status')->badge()->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->color(fn (string $state) => match ($state) {
                        'approved' => 'success', 'pending' => 'warning', 'rejected', 'blocked' => 'danger', default => 'gray',
                    }),
                self::detail('submitted_at', 'Submitted')->dateTime('d M Y, H:i', timezone: 'Asia/Kolkata'),
                self::detail('reviewed_at', 'Reviewed')->dateTime('d M Y, H:i', timezone: 'Asia/Kolkata'),
                self::detail('answers.8.consent_at', 'Consent recorded')->dateTime('d M Y, H:i', timezone: 'Asia/Kolkata'),
            ]),
            Group::make([
                Group::make([
                    Section::make('Personal and account details')->compact()->columns(['default' => 2])->schema([
                        self::detail('display_name', 'Display name', 1),
                        self::detail('date_of_birth', 'Date of birth', 1)->date(),
                        self::detail('gender', 'Gender', 1)->formatStateUsing(fn (string $state) => $state === 'nonbinary' ? 'Non-binary' : ucfirst($state)),
                        self::detail('user.email', 'Email address'),
                        self::detail('user.mobile', 'Mobile number'),
                        self::detail('user.mobile_verified_at', 'Mobile verified')->dateTime('d M Y, H:i', timezone: 'Asia/Kolkata'),
                        self::detail('user.email_verified_at', 'Email verified')->dateTime('d M Y, H:i', timezone: 'Asia/Kolkata'),
                    ]),
                    Section::make('Language and community')->compact()->columns(['default' => 2, 'xl' => 3])->schema([
                        self::detail('answers.2.mother_tongue', 'Mother tongue'),
                        self::detail('answers.2.religion', 'Religion'),
                        self::detail('answers.2.community', 'Community'),
                    ]),
                    Section::make('Location and career')->compact()->columns(['default' => 2, 'xl' => 3])->schema([
                        self::detail('city', 'City', 3),
                        self::detail('marriage_status', 'Marriage status', 3),
                        self::detail('education', 'Education', 3),
                        self::detail('occupation', 'Occupation', 3),
                    ]),
                    Section::make('Birth details')->compact()->columns(['default' => 2])->schema([
                        self::detail('answers.5.birth_time', 'Birth time'),
                        self::detail('answers.5.birth_city', 'Birth city'),
                    ]),
                ])->columnSpan(1),
                Group::make([
                    Section::make('Family and lifestyle')->compact()->columns(['default' => 2])->schema([
                        self::detail('answers.4.father_name', 'Father’s name'),
                        self::detail('answers.4.mother_name', 'Mother’s name'),
                        self::detail('answers.4.brothers', 'Brothers'),
                        self::detail('answers.4.sisters', 'Sisters'),
                        self::detail('answers.4.family_summary', 'Family background')->columnSpanFull(),
                        self::detail('answers.4.lifestyle_summary', 'Lifestyle')->columnSpanFull(),
                        self::detail('answers.4.diet', 'Diet')->formatStateUsing(self::diet(...)),
                        self::detail('answers.4.interests', 'Interests'),
                        self::detail('answers.4.permanent_address', 'Permanent address')->columnSpanFull(),
                        self::detail('answers.4.residential_address', 'Residential address')->columnSpanFull(),
                    ]),
                    Section::make('Visibility and privacy')->compact()->columns(['default' => 2, 'xl' => 3])->schema([
                        IconEntry::make('discoverable')->label('Profile discovery enabled')->boolean()
                            ->state(fn (Profile $record) => $record->answers[6]['discoverable'] ?? $record->discoverable),
                        IconEntry::make('contact_sharing')->label('Contact sharing')->boolean(),
                        IconEntry::make('share_visits')->label('Share visits')->boolean(),
                    ]),
                    Section::make('Partner preferences')->compact()->columns(['default' => 2, 'xl' => 3])->schema([
                        self::detail('answers.7.age_min', 'Minimum age'),
                        self::detail('answers.7.age_max', 'Maximum age'),
                        self::detail('answers.7.preferred_city', 'Preferred cities'),
                        self::detail('answers.7.preferred_education', 'Preferred education'),
                        self::detail('answers.7.preferred_occupation', 'Preferred occupations'),
                        self::detail('answers.7.preferred_language', 'Preferred languages'),
                        self::detail('answers.7.preferred_diet', 'Preferred diet')->formatStateUsing(self::diet(...)),
                    ]),
                ])->columnSpan(1),
            ])->columnSpanFull()->extraAttributes(['class' => 'profile-detail-columns'])->columns(['default' => 1, 'sm' => 2]),
            Section::make('Photos shared with members')->compact()->columnSpanFull()
                ->extraAttributes(['class' => 'profile-photo-gallery'])->schema([
                ViewEntry::make('moderation_photos')->hiddenLabel()->view('filament.profile-photos', fn (Profile $record) => [
                    'photos' => $this->galleryPhotos($record),
                    'emptyMessage' => $this->emptyPhotoGalleryMessage(),
                ]),
            ]),
        ])->columns(['default' => 1, 'sm' => 2]);
    }

    protected function galleryPhotos(Profile $profile): Collection
    {
        return Photo::query()->where('brand_id', $profile->brand_id)
            ->where('user_id', $profile->user_id)->where('visibility', 'members')->oldest('id')->get();
    }

    protected function emptyPhotoGalleryMessage(): string
    {
        return 'No photos shared with members.';
    }

    private static function detail(string $field, string $label, ?int $step = null): TextEntry
    {
        $entry = TextEntry::make($field)->label($label)->placeholder('—');

        if ($step !== null) {
            $entry->state(fn (Profile $record) => $record->{$field} ?? $record->answers[$step][$field] ?? null);
        }

        return $entry;
    }

    private static function diet(string $state): string
    {
        return $state === 'nonvegetarian' ? 'Non-vegetarian' : ucfirst($state);
    }
}
