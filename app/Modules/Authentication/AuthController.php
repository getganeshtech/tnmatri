<?php

namespace App\Modules\Authentication;

use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\CMS\MailChannel;
use App\Modules\Profile\Profile;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController
{
    public function register(Request $request, SmsVerification $sms): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'name' => ['required_with:mobile', 'nullable', 'string', 'max:50'],
            'mobile' => ['required_with:name', 'nullable', 'string', 'max:30'],
        ]);
        $details = null;
        if (isset($data['name'], $data['mobile'])) {
            $details = ['name' => $data['name'], 'mobile' => $this->normalizeMobile($data['mobile'])];
        }
        $brand = $request->attributes->get(Brand::class);
        $email = Str::lower($data['email']);
        $challenge = Str::uuid()->toString();
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $method = in_array($brand->otp_method, ['sms', 'email', 'both'], true) ? $brand->otp_method : 'sms';
        $hasMobile = $details !== null;
        // "both" without a mobile degrades to email-only delivery.
        $channel = $method === 'email' || ! $hasMobile ? 'email' : ($method === 'both' ? 'both' : 'sms');
        $emailChannel = $channel === 'sms' ? null : MailChannel::forCategory($brand->id, 'account');
        $emailUnavailable = $emailChannel === null && app()->isProduction()
            && in_array(config('mail.default'), ['log', 'array', 'failover', 'roundrobin'], true);

        if ($channel !== 'email') {
            if ($channel === 'both' && $emailUnavailable) {
                $channel = 'sms';
            }
            $key = 'registration-sms:'.hash_hmac('sha256', $details['mobile'], config('app.key'));
            abort_if(RateLimiter::tooManyAttempts($key, 3) || RateLimiter::hit($key, 600) > 3, 429);
        } else {
            abort_if($emailUnavailable, 503);
        }

        $registrationCode = RegistrationCode::create([
            'id' => $challenge,
            'brand_id' => $brand->id,
            'email' => $email,
            'digest' => RegistrationCode::digest($challenge, $channel === 'email' ? $code : 'sms:'.$code),
            'expires_at' => now()->addMinutes(10),
            'registration_details' => $details,
            'channel' => $channel,
        ]);

        $smsDelivered = false;
        try {
            if ($channel !== 'email') {
                $sms->send($details['mobile'], $code, $challenge);
                $smsDelivered = true;
            }
        } catch (\Throwable $exception) {
            if ($channel === 'sms') {
                $registrationCode->delete();
                throw $exception;
            }
            report($exception); // 'both': fall through to the email leg
        }
        try {
            if ($channel !== 'sms') {
                $text = "Your {$brand->name} registration code is {$code}. It expires in 10 minutes.";
                $subject = "Your {$brand->name} registration code";
                if ($emailChannel) {
                    $emailChannel->deliver($email, $subject, '<p>'.e($text).'</p>', $text);
                } else {
                    Mail::raw($text, fn ($message) => $message->to($email)->subject($subject));
                }
            }
        } catch (\Throwable $exception) {
            if ($channel === 'email' || ! $smsDelivered) {
                $registrationCode->delete();
                report($exception);
                abort(503, 'Code delivery is temporarily unavailable.');
            }
            report($exception); // 'both' and the SMS leg already delivered a usable code
        }

        return response()->json([
            'challenge_id' => $challenge,
            'sms_required' => $channel !== 'email',
            'channel' => $channel,
        ], 202);
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'code' => ['nullable', 'string', 'regex:/\A[0-9]{6}\z/'],
            'sms_code' => ['nullable', 'string', 'regex:/\A[0-9]{6}\z/'],
            'sms_proof' => ['nullable', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'password' => ['required', 'string', 'max:72', Password::min(12), 'confirmed', $this->passwordByteLimit(...)],
        ]);
        $brand = $request->attributes->get(Brand::class);

        try {
            $user = DB::transaction(function () use ($brand, $data) {
                $challenge = $this->openChallenge($brand, $data['challenge_id']);
                if (! $challenge) {
                    return null;
                }

                $details = $challenge->registration_details;
                [$digest, $code] = match (true) {
                    $challenge->sms_proof_digest !== null => [$challenge->sms_proof_digest, 'proof:'.($data['sms_proof'] ?? '')],
                    $details !== null && $challenge->channel !== 'email' => [$challenge->sms_digest ?? $challenge->digest, 'sms:'.($data['sms_code'] ?? '')],
                    default => [$challenge->digest, $data['code'] ?? ''],
                };
                if (! hash_equals($digest, RegistrationCode::digest($challenge->id, $code))) {
                    $challenge->increment('attempts');

                    return null;
                }

                $challenge->update(['consumed_at' => now(), 'registration_details' => null, 'sms_digest' => null, 'sms_proof_digest' => null]);
                if (User::query()->where('brand_id', $brand->id)->where('email', $challenge->email)->exists()) {
                    return null;
                }

                $channel = $challenge->channel;
                $user = User::create([
                    'brand_id' => $brand->id,
                    'email' => $challenge->email,
                    'password' => $data['password'],
                    'email_verified_at' => $channel === 'email' ? now() : null,
                    'mobile' => $details['mobile'] ?? null,
                    'mobile_verified_at' => $details ? ($channel === 'sms' ? now() : null) : null,
                ]);
                if ($details) {
                    $user->profile()->create([
                        'brand_id' => $user->brand_id,
                        'public_id' => Str::ulid()->toString(),
                        'answers' => [1 => ['display_name' => $details['name']]],
                    ]);
                }

                return $user;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $user = null;
        }

        if (! $user) {
            if (isset($data['sms_proof'])) {
                throw ValidationException::withMessages(['sms_proof' => 'Your SMS verification could not be used. Restart registration for a new code.']);
            }
            throw ValidationException::withMessages(['code' => 'The verification code could not be used. Check it or request a new code.']);
        }

        $mail = app(\App\Modules\Notification\SiteEmails::class);
        if ($user->email_verified_at) {
            $mail->member($user->id, 'Welcome to '.$brand->name, 'Your account is ready. Complete your profile and submit it for review.', 'Complete my profile', '/profile');
        } else {
            $mail->verifyAddress($user, welcome: true);
        }

        return $this->token($user, 201);
    }

    public function checkSms(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'sms_code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/'],
        ]);
        $brand = $request->attributes->get(Brand::class);
        $proof = DB::transaction(function () use ($brand, $data): ?string {
            $challenge = $this->openChallenge($brand, $data['challenge_id']);
            if (! $challenge || $challenge->sms_proof_digest !== null) {
                return null;
            }
            // A null channel is a legacy SMS challenge; only explicit 'email' uses the unprefixed digest.
            $prefix = $challenge->channel === 'email' ? '' : 'sms:';
            if (! hash_equals($challenge->digest, RegistrationCode::digest($challenge->id, $prefix.$data['sms_code']))) {
                $challenge->increment('attempts');

                return null;
            }

            $proof = bin2hex(random_bytes(32));
            $challenge->update([
                'sms_proof_digest' => RegistrationCode::digest($challenge->id, 'proof:'.$proof),
                'expires_at' => now()->addMinutes(10),
                'attempts' => 0,
            ]);

            return $proof;
        }, 3);
        if ($proof === null) {
            throw ValidationException::withMessages(['sms_code' => 'The SMS code could not be verified. Check it or request a new code.']);
        }

        return response()->json(['sms_proof' => $proof])->header('Cache-Control', 'no-store');
    }

    private function openChallenge(Brand $brand, string $id): ?RegistrationCode
    {
        return RegistrationCode::query()->where('brand_id', $brand->id)->whereNull('consumed_at')
            ->where('expires_at', '>', now())->where('attempts', '<', 5)->lockForUpdate()->find($id);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:190'],
            'password' => ['required', 'string', 'max:72', $this->passwordByteLimit(...)],
        ]);
        $brand = $request->attributes->get(Brand::class);
        $user = User::query()->where('brand_id', $brand->id)->where('email', Str::lower($data['email']))->first();
        $guard = auth()->guard('web')->getProvider();
        $authenticated = $user && $guard->validateCredentials($user, ['password' => $data['password']]);
        if (! $user) {
            password_verify($data['password'], config('matrimony.dummy_password'));
        }

        if (! $authenticated || (! $user->email_verified_at && ! $user->mobile_verified_at && ! $user->staff_provisioned)) {
            throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
        }

        if (in_array($user->profile?->status, Profile::STAFF_LOCKED, true)) {
            throw ValidationException::withMessages(['email' => 'Your profile is unavailable. Contact support for help.']);
        }
        $guard->rehashPasswordIfRequired($user, ['password' => $data['password']]);

        return $this->token($user);
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function token(User $user, int $status = 200): JsonResponse
    {
        $minutes = config('matrimony.token_minutes');
        $token = $user->createToken('member', ['member'], now()->addMinutes($minutes));

        return response()->json(['token' => $token->plainTextToken, 'expires_in' => $minutes * 60], $status)
            ->header('Cache-Control', 'no-store');
    }

    private function passwordByteLimit(string $attribute, mixed $value, \Closure $fail): void
    {
        if (is_string($value) && strlen($value) > 72) {
            $fail('The password must fit within 72 UTF-8 bytes.');
        }
    }

    private function normalizeMobile(string $mobile): string
    {
        $number = preg_replace('/[ ()-]+/', '', $mobile);
        if (preg_match('/\A[6-9][0-9]{9}\z/', $number)) {
            return '+91'.$number;
        }
        if (! preg_match('/\A\+[1-9][0-9]{7,14}\z/', $number)) {
            throw ValidationException::withMessages(['mobile' => 'Enter a 10-digit Indian mobile number or include your country code.']);
        }

        return $number;
    }
}
