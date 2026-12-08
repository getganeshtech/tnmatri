<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Profile\Profile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;

/**
 * Test-only sample data: approved + discoverable women for the homepage/city previews,
 * with active paid packages on two of them. Run:
 *   php -d extension_dir="C:/xampp/php/ext" -d extension=php_intl artisan db:seed --class=SampleWomenSeeder --force
 */
class SampleWomenSeeder extends Seeder
{
    public function run(): void
    {
        $brandId = 1;
        $now = now();
        $dummyPassword = config('matrimony.dummy_password');

        $samples = [
            [
                'email' => 'sample.karthika@gmail.com',
                'mobile' => '+91 98401 00001',
                'display_name' => 'Karthika',
                'city' => 'Chennai',
                'gender' => 'woman',
                'date_of_birth' => '1994-04-18',
                'education' => 'B.Com.',
                'occupation' => 'Banker',
                'marriage_status' => 'Never married',
                'mother_tongue' => 'Tamil',
                'community' => 'Muthuraja',
                'photo' => 'profile-photo-karthika.jpg',
                'package' => 'gold', // Gold membership (75 contact credits)
            ],
            [
                'email' => 'sample.meera@gmail.com',
                'mobile' => '+91 98401 00002',
                'display_name' => 'Meera',
                'city' => 'Chennai',
                'gender' => 'woman',
                'date_of_birth' => '1996-08-02',
                'education' => 'M.Sc.',
                'occupation' => 'Doctor',
                'marriage_status' => 'Never married',
                'mother_tongue' => 'Tamil',
                'community' => 'Agamudayar',
                'photo' => 'profile-photo-meera.jpg',
                'package' => 'silver', // Silver membership (25 contact credits)
            ],
            [
                'email' => 'sample.divya@gmail.com',
                'mobile' => '+91 98401 00003',
                'display_name' => 'Divya',
                'city' => 'Tiruchirappalli',
                'gender' => 'woman',
                'date_of_birth' => '1998-11-25',
                'education' => 'B.E.',
                'occupation' => 'Engineer',
                'marriage_status' => 'Never married',
                'mother_tongue' => 'Tamil',
                'community' => 'Gounder',
                'photo' => 'profile-photo-divya.jpg',
                'package' => null, // free-tier woman (chat is free for everyone)
            ],
        ];

        $plans = [
            'silver' => ['amount_minor' => 99900, 'duration_hours' => 2160, 'contact_credits' => 25, 'boost_credits' => 0],
            'gold' => ['amount_minor' => 199900, 'duration_hours' => 4320, 'contact_credits' => 75, 'boost_credits' => 3],
        ];

        foreach ($samples as $s) {
            if (User::query()->where('email', $s['email'])->exists()) {
                $this->command->info("skip {$s['email']} (exists)");
                continue;
            }

            DB::transaction(function () use ($brandId, $now, $dummyPassword, $s, $plans) {
                $user = User::create([
                    'brand_id' => $brandId,
                    'email' => $s['email'],
                    'email_verified_at' => $now,
                    'mobile' => $s['mobile'],
                    'mobile_verified_at' => $now,
                    'password' => Hash::make('Sample@12345'),
                ]);
                $profile = new Profile([
                    'public_id' => Str::ulid()->toString(),
                    'brand_id' => $brandId,
                    'user_id' => $user->id,
                    'status' => 'approved',
                    'next_step' => 9,
                    'discoverable' => true,
                    'display_name' => $s['display_name'],
                    'city' => $s['city'],
                    'gender' => $s['gender'],
                    'education' => $s['education'],
                    'occupation' => $s['occupation'],
                    'marriage_status' => $s['marriage_status'],
                    'date_of_birth' => $s['date_of_birth'],
                    'submitted_at' => $now,
                    'contact_sharing' => true,
                ]);
                $profile->answers = [
                    1 => ['display_name' => $s['display_name'], 'date_of_birth' => $s['date_of_birth'], 'gender' => $s['gender']],
                    2 => ['mother_tongue' => $s['mother_tongue'], 'religion' => 'Hindu', 'community' => $s['community']],
                    3 => ['city' => $s['city'], 'education' => $s['education'], 'occupation' => $s['occupation'], 'marriage_status' => $s['marriage_status']],
                    6 => ['discoverable' => true],
                    8 => ['consent' => true, 'consent_at' => $now->toISOString()],
                ];
                $profile->reviewed_at = $now;
                $profile->discoverable_since = $now;
                $profile->search_listing_opted_in_at = $now;
                $profile->save();
                $this->command->info("user {$user->id} / profile {$profile->public_id} / {$profile->profile_code}");

                $photoId = Str::ulid()->toString();
                $path = 'member-photos/'.$brandId.'/'.$photoId.'.jpg';
                Storage::disk('local')->put($path, $this->placeholderImage($s['display_name']));
                DB::table('profile_photos')->insert([
                    'public_id' => $photoId, 'brand_id' => $brandId, 'user_id' => $user->id,
                    'path' => $path, 'visibility' => 'members', 'status' => 'approved',
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $this->command->info("photo {$photoId}");

                if ($s['package'] && isset($plans[$s['package']])) {
                    $plan = $plans[$s['package']];
                    $orderId = DB::table('orders')->insertGetId([
                        'public_id' => Str::ulid()->toString(),
                        'brand_id' => $brandId,
                        'user_id' => $user->id,
                        'client_id' => (string) Str::uuid(),
                        'kind' => 'membership',
                        'product_slug' => $s['package'],
                        'product_version' => 1,
                        'product_name' => ucfirst($s['package']),
                        'amount_minor' => $plan['amount_minor'],
                        'currency' => 'INR',
                        'duration_hours' => $plan['duration_hours'],
                        'contact_credits' => $plan['contact_credits'],
                        'boost_credits' => $plan['boost_credits'],
                        'method' => 'manual_membership',
                        'status' => 'paid',
                        'paid_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    DB::table('subscriptions')->insert([
                        'order_id' => $orderId,
                        'user_id' => $user->id,
                        'starts_at' => $now,
                        'ends_at' => $now->copy()->addHours($plan['duration_hours']),
                        'contact_remaining' => $plan['contact_credits'],
                        'boost_remaining' => $plan['boost_credits'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $this->command->info("order {$orderId} ({$s['package']}) + active subscription");

                    if ($plan['boost_credits'] > 0) {
                        $boostStart = $now;
                        $boostEnd = $now->copy()->addHours(720);
                        DB::table('boost_orders')->insert([
                            'public_id' => Str::ulid()->toString(),
                            'order_id' => $orderId,
                            'subscription_id' => null,
                            'user_id' => $user->id,
                            'client_id' => (string) Str::uuid(),
                            'duration_hours' => 720,
                            'starts_at' => $boostStart,
                            'ends_at' => $boostEnd,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                        $this->command->info('VIP Spotlight boost (active 30 days)');
                    }
                }
            }, 3);
        }
    }

    private function placeholderImage(string $name): string
    {
        $img = imagecreatetruecolor(640, 640);
        $bg = imagecolorallocate($img, 186, 138, 157);
        $ink = imagecolorallocate($img, 33, 24, 30);
        imagefill($img, 0, 0, $bg);
        imagestring($img, 5, 18, 24, 'Sample photo', $ink);
        imagestring($img, 5, 18, 40, $name, $ink);
        ob_start();
        imagejpeg($img, null, 82);
        imagedestroy($img);

        return ob_get_contents();
    }
}
