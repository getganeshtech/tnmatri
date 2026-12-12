<?php

namespace App\Modules\Authentication;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MemberMobileVerification
{
    public function send(User $member, SmsVerification $sms): bool
    {
        $key = $this->key($member);
        if (! Cache::add($key.':resend', true, now()->addMinute())) {
            return false;
        }

        return Cache::lock($key.':lock', 15)->block(2, function () use ($member, $sms, $key): bool {
            $member->refresh();
            if ($member->mobile_verified_at || ! filled($member->mobile)) {
                return false;
            }

            $id = (string) Str::ulid();
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $sms->send($member->mobile, $code, $id);
            Cache::put($key, [
                'digest' => RegistrationCode::digest($id, $member->mobile.':'.$code),
                'id' => $id,
                'attempts' => 0,
                'expires' => now()->addMinutes(10)->timestamp,
            ], now()->addMinutes(10));

            return true;
        });
    }

    public function confirm(User $member, #[\SensitiveParameter] string $code): void
    {
        $key = $this->key($member);
        $confirmed = Cache::lock($key.':lock', 15)->block(2, function () use ($member, $code, $key): bool {
            $challenge = Cache::get($key);
            if (! $challenge || $challenge['expires'] <= now()->timestamp || $challenge['attempts'] >= 5) {
                return false;
            }

            $challenge['attempts']++;
            Cache::put($key, $challenge, $challenge['expires'] - now()->timestamp);

            $verified = DB::transaction(function () use ($member, $code, $challenge): bool {
                $account = User::whereKey($member->id)->lockForUpdate()->firstOrFail();
                if (! filled($account->mobile) || ! hash_equals($challenge['digest'], RegistrationCode::digest($challenge['id'], $account->mobile.':'.$code))) {
                    return false;
                }
                if (! $account->mobile_verified_at) {
                    $account->update(['mobile_verified_at' => now()]);
                }

                return true;
            });

            if ($verified) {
                Cache::forget($key);
            }

            return $verified;
        });

        if (! $confirmed) {
            throw ValidationException::withMessages(['code' => 'The code could not be verified. Check it or request a new code.']);
        }
    }

    private function key(User $member): string
    {
        return 'member-mobile-verification:'.$member->id;
    }
}
