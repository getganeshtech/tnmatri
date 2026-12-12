<?php

namespace App\Modules\Profile;

use App\Modules\Matchmaking\BirthOptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class Biodata
{
    public function details(Profile $profile, bool $staff = false): array
    {
        $answers = $profile->answers ?? [];
        $birthDate = $profile->date_of_birth ?? ($answers[1]['date_of_birth'] ?? null);
        $gender = $profile->gender ?? ($answers[1]['gender'] ?? null);
        $diet = $answers[4]['diet'] ?? null;

        return [
            'portrait' => $this->portrait($profile),
            'name' => $profile->display_name ?? ($answers[1]['display_name'] ?? 'Member profile'),
            'personal' => array_filter([
                'Name' => $profile->display_name ?? ($answers[1]['display_name'] ?? null),
                'Profile ID' => $profile->profile_code,
                'Date of birth' => $birthDate ? Carbon::parse($birthDate)->format('d F Y') : null,
                'Time of birth' => $answers[5]['birth_time'] ?? null,
                'Place of birth' => $answers[5]['birth_city'] ?? null,
                'Star (Nakshatra)' => BirthOptions::STARS[$answers[5]['nakshatra'] ?? -1] ?? null,
                'Rasi' => BirthOptions::RASIS[$answers[5]['rasi'] ?? -1] ?? null,
                'Padham' => BirthOptions::PADAMS[$answers[5]['nakshatra_pada'] ?? 0] ?? null,
                'Gender' => match ($gender) {
                    'nonbinary' => 'Non-binary', 'undisclosed', null => null, default => ucfirst($gender),
                },
                'Mother tongue' => $answers[2]['mother_tongue'] ?? null,
                'Religion' => $answers[2]['religion'] ?? null,
                'Community' => $answers[2]['community'] ?? null,
                'Sub Community' => $answers[2]['sub_community'] ?? null,
                'Marriage status' => $profile->marriage_status ?? ($answers[3]['marriage_status'] ?? null),
                'Education' => $profile->education ?? ($answers[3]['education'] ?? null),
                'Occupation' => $profile->occupation ?? ($answers[3]['occupation'] ?? null),
                'Diet' => $diet === 'nonvegetarian' ? 'Non-vegetarian' : ucfirst($diet ?? ''),
                'Interests' => $answers[4]['interests'] ?? null,
            ]),
            'family' => array_filter([
                'Father’s name' => $answers[4]['father_name'] ?? null,
                'Mother’s name' => $answers[4]['mother_name'] ?? null,
                'Brothers' => self::compactLines($answers[4]['brothers'] ?? null),
                'Sisters' => self::compactLines($answers[4]['sisters'] ?? null),
                'Family background' => $answers[4]['family_summary'] ?? null,
                'Lifestyle' => $answers[4]['lifestyle_summary'] ?? null,
            ]),
            'contact' => array_filter([
                'City' => $profile->city ?? ($answers[3]['city'] ?? null),
                'Mobile number' => $profile->user?->mobile,
                'Email address' => $profile->user?->email,
                'Permanent address' => self::compactLines($answers[4]['permanent_address'] ?? null),
                'Residential address' => self::compactLines($answers[4]['residential_address'] ?? null),
            ]),
            'preferences' => $staff ? array_filter([
                'Minimum age' => $answers[7]['age_min'] ?? null,
                'Maximum age' => $answers[7]['age_max'] ?? null,
                'Preferred cities' => $answers[7]['preferred_city'] ?? null,
                'Preferred education' => $answers[7]['preferred_education'] ?? null,
                'Preferred occupations' => $answers[7]['preferred_occupation'] ?? null,
                'Preferred languages' => $answers[7]['preferred_language'] ?? null,
                'Preferred diet' => $answers[7]['preferred_diet'] ?? null,
            ]) : [],
            'account' => $staff ? array_filter([
                'Mobile verified' => $profile->user?->mobile_verified_at?->copy()->timezone('Asia/Kolkata')->format('d M Y, H:i'),
                'Email verified' => $profile->user?->email_verified_at?->copy()->timezone('Asia/Kolkata')->format('d M Y, H:i'),
            ]) : [],
        ];
    }

    private static function compactLines(?string $value): ?string
    {
        return $value === null ? null : preg_replace('/\s*\R\s*/u', ', ', trim($value));
    }

    private function portrait(Profile $profile): ?string
    {
        $photo = Photo::query()->where('brand_id', $profile->brand_id)->where('user_id', $profile->user_id)
            ->where('visibility', 'members')->where('status', 'approved')->orderByDesc('is_primary')->oldest('id')->first();
        $bytes = $photo ? Storage::disk('local')->get($photo->path) : null;

        return is_string($bytes) ? base64_encode($bytes) : null;
    }
}
