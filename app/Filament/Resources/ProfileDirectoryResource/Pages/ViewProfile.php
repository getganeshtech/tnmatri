<?php

namespace App\Filament\Resources\ProfileDirectoryResource\Pages;

use App\Filament\Resources\ProfileActions;
use App\Filament\ProfilePurchases;
use App\Filament\Resources\ProfileDirectoryResource;
use App\Filament\StaffUser;
use App\Modules\Profile\Photos;
use App\Models\User;
use App\Modules\Authentication\MemberMobileVerification;
use App\Modules\Authentication\SmsVerification;
use App\Modules\Notification\SiteEmails;
use App\Modules\Profile\Photo;
use App\Modules\Profile\Profile;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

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
            ProfileActions::openMemberAccount(),
            Action::make('printPreview')->label('A4 print view')->icon('heroicon-o-printer')->color('gray')
                ->url(ProfileDirectoryResource::getUrl('print', ['record' => $this->getRecord()->profile_code])),
            Action::make('downloadBiodata')->label('Download Biodata PDF')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->url(route('filament.moderation.biodata.download', ['code' => $this->getRecord()->profile_code])),
            Action::make('porutham')->label('10 Porutham')->color('gray')
                ->url(ProfileDirectoryResource::getUrl('porutham', ['record' => $this->getRecord()->profile_code])),
            Action::make('addProfilePhotos')->label('Add photos')->icon('heroicon-o-arrow-up-tray')->schema([
                FileUpload::make('photos')->label('Photos')->image()->multiple()->maxFiles(Photos::MAX_PHOTOS)->maxSize(4096)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->storeFiles(false)->required()
                    ->helperText('Photos are stored privately and submitted for member photo review. Up to 8 photos, 4 MB each.'),
            ])->visible(fn (Profile $record) => ProfileDirectoryResource::canEdit($record)
                && $this->galleryPhotos($record)->count() < Photos::MAX_PHOTOS)
                ->action(function (array $data, Profile $record): void {
                    $staff = Filament::auth()->user();
                    abort_unless($staff instanceof StaffUser && $staff->allows('brand_admin', 'moderator')
                        && (int) $staff->brand_id === (int) $record->brand_id, 403);
                    abort_if($this->galleryPhotos($record)->count() + count($data['photos']) > Photos::MAX_PHOTOS, 422,
                        'This member gallery has room for up to eight photos.');
                    $member = $record->user()->where('brand_id', $record->brand_id)->firstOrFail();
                    foreach ($data['photos'] as $file) {
                        app(Photos::class)->store($member, $file, 'members');
                    }
                    \Illuminate\Support\Facades\DB::table('audit_logs')->insert([
                        'brand_id' => $staff->brand_id, 'staff_user_id' => $staff->id,
                        'subject_public_id' => $record->public_id, 'action' => 'photo.staff-added',
                        'created_at' => now(),
                    ]);
                    Notification::make()->title('Photos added to review queue')->success()->send();
                }),
            Action::make('removeProfilePhoto')->label('Remove photo')->icon('heroicon-o-trash')->color('danger')
                ->schema([
                    Select::make('photo')->label('Choose a photo')->options(fn (Profile $record) => $this->galleryPhotos($record)
                        ->mapWithKeys(fn (Photo $photo) => [$photo->public_id => ucfirst($photo->status).' · '.ucfirst($photo->visibility).' · '.substr($photo->public_id, -6)])
                        ->all())->required()->native(false),
                ])->requiresConfirmation()->modalHeading('Remove profile photo?')
                ->modalDescription('This permanently removes the selected photo from this member’s private gallery.')
                ->visible(fn (Profile $record) => ProfileDirectoryResource::canEdit($record) && $this->galleryPhotos($record)->isNotEmpty())
                ->action(function (array $data, Profile $record): void {
                    $staff = Filament::auth()->user();
                    abort_unless($staff instanceof StaffUser, 403);
                    app(Photos::class)->removeForStaff($staff, $record, $data['photo']);
                    Notification::make()->title('Photo removed')->success()->send();
                }),
            ...ProfileActions::reviewActions(),
        ];
    }

    private function verificationMember(): User
    {
        $profile = $this->getRecord()->fresh();
        abort_unless($profile && ProfileDirectoryResource::canEdit($profile), 403);

        return $profile->user()->where('brand_id', $profile->brand_id)->firstOrFail();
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
                        self::detail('user.mobile_verified_at', 'Mobile OTP verification')->dateTime('d M Y, H:i', timezone: 'Asia/Kolkata')
                            ->placeholder('Not verified')->belowContent(
                                Action::make('requestMobileVerification')->label('Send SMS Code')->requiresConfirmation()
                                    ->modalDescription('The member enters the 6-digit code on their account: Dashboard → Verify Mobile Number. Ask the member to sign in on their phone and submit the code they received by SMS.')
                                    ->visible(fn (Profile $record) => ProfileDirectoryResource::canEdit($record) && filled($record->user?->mobile) && ! $record->user->mobile_verified_at)
                                    ->action(function (MemberMobileVerification $verification, SmsVerification $sms): void {
                                        $member = $this->verificationMember();
                                        try {
                                            $sent = $verification->send($member, $sms);
                                        } catch (HttpException $exception) {
                                            if ($exception->getStatusCode() !== 503) {
                                                throw $exception;
                                            }
                                            Notification::make()->title('SMS delivery is unavailable')->danger()->send();

                                            return;
                                        }
                                        $sent ? Notification::make()->title('SMS code requested')->success()->send()
                                            : Notification::make()->title('No new code requested')->body('Check the verification status or try again in a minute.')->warning()->send();
                                    }),
                            ),
                        self::detail('user.email_verified_at', 'Email verification')->dateTime('d M Y, H:i', timezone: 'Asia/Kolkata')
                            ->placeholder('Not verified')->belowContent(
                                Action::make('requestEmailVerification')->label('Send Verification Email')->requiresConfirmation()
                                    ->visible(fn (Profile $record) => ProfileDirectoryResource::canEdit($record) && filled($record->user?->email) && ! $record->user->email_verified_at)
                                    ->action(function (SiteEmails $mail): void {
                                        $member = $this->verificationMember();
                                        if ($member->email_verified_at || ! Cache::add('mail:verify:'.$member->id, true, now()->addMinute())) {
                                            Notification::make()->title('No new email requested')->body('Check the verification status or try again in a minute.')->warning()->send();

                                            return;
                                        }
                                        $mail->verifyAddress($member);
                                        Notification::make()->title('Verification email queued')->success()->send();
                                    }),
                            ),
                    ]),
                    Section::make('Language and community')->compact()->columns(['default' => 2, 'xl' => 3])->schema([
                        self::detail('answers.2.mother_tongue', 'Mother tongue'),
                        self::detail('answers.2.religion', 'Religion'),
                        self::detail('answers.2.community', 'Community'),
                        self::detail('answers.2.sub_community', 'Sub Community'),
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
                        self::detail('answers.5.nakshatra', 'Star (Nakshatra)')->formatStateUsing(fn ($state) => \App\Modules\Matchmaking\BirthOptions::STARS[$state] ?? null),
                        self::detail('answers.5.rasi', 'Rasi')->formatStateUsing(fn ($state) => \App\Modules\Matchmaking\BirthOptions::RASIS[$state] ?? null),
                        self::detail('answers.5.nakshatra_pada', 'Padham')->formatStateUsing(fn ($state) => \App\Modules\Matchmaking\BirthOptions::PADAMS[$state] ?? null),
                    ]),
                ])->columnSpan(1),
                Group::make([
                    Section::make('Family and lifestyle')->compact()->columns(['default' => 2])->schema([
                        self::detail('answers.4.father_name', 'Father’s name'),
                        self::detail('answers.4.mother_name', 'Mother’s name'),
                        self::detail('answers.4.brothers', 'Brothers')->formatStateUsing(self::titleCase(...)),
                        self::detail('answers.4.sisters', 'Sisters')->formatStateUsing(self::titleCase(...)),
                        self::detail('answers.4.family_summary', 'Family background')->formatStateUsing(self::titleCase(...))->columnSpanFull(),
                        self::detail('answers.4.lifestyle_summary', 'Lifestyle')->formatStateUsing(self::titleCase(...))->columnSpanFull(),
                        self::detail('answers.4.diet', 'Diet')->formatStateUsing(self::diet(...)),
                        self::detail('answers.4.interests', 'Interests')->formatStateUsing(self::titleCase(...)),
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
            Section::make('Plan and purchase details')->compact()->columnSpanFull()->schema([
                ViewEntry::make('purchase_history')->hiddenLabel()->view('filament.services.profile-purchases', fn (Profile $record) => [
                    'membership' => ProfilePurchases::withMembership(Profile::query())->findOrFail($record->id),
                    'orders' => ProfilePurchases::history($record)->simplePaginate(15, pageName: 'purchases')
                        ->withPath(ProfileDirectoryResource::getUrl('view', ['record' => $record->profile_code])),
                ]),
            ]),
            Section::make('Profile photos')->compact()->columnSpanFull()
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

    private static function titleCase(?string $state): ?string
    {
        if (blank($state)) {
            return $state;
        }

        return collect(explode(',', $state))
            ->map(fn (string $part) => Str::headline(trim($part)))
            ->implode(', ');
    }
}
