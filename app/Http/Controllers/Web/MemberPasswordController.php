<?php

namespace App\Http\Controllers\Web;

use App\Models\User;
use App\Modules\Authentication\MemberMobileVerification;
use App\Modules\Authentication\SmsVerification;
use App\Modules\Brand\Brand;
use App\Modules\Notification\SiteEmails;
use App\Services\Web\InternalApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;

class MemberPasswordController
{
    public function forgot()
    {
        return $this->form('forgot');
    }

    public function send(Request $request, SiteEmails $mail)
    {
        $input = $request->validate(['email' => ['required', 'email:rfc', 'max:190']]);
        $email = strtolower($input['email']);
        $member = User::where('brand_id', $this->brandId())->where('email', $email)->whereNotNull('email_verified_at')->first();
        if ($member && Cache::add('mail:password-reset:'.$member->id, true, now()->addMinute())) {
            $link = URL::temporarySignedRoute('member.reset', now()->addMinutes(30), [
                'member' => $member->id, 'version' => $this->version($member),
            ], absolute: false);
            $mail->member($member->id, 'Reset your Tamizhan Matrimony password', 'Use this link within 30 minutes to choose a new password. If you didn’t request a reset, you can ignore this email.', 'Reset my password', $link);
        }

        return back()->with('success', 'If a verified account matches that email, we’ll send a reset link.');
    }

    public function reset(Request $request, int $member)
    {
        $account = $this->account($member);
        abort_unless(is_string($request->query('version')) && hash_equals($this->version($account), $request->query('version')), 403);

        return $this->form('reset', $request->getRequestUri());
    }

    public function update(Request $request, int $member, SiteEmails $mail)
    {
        $data = $request->validate(['password' => ['required', 'string', 'confirmed', Password::min(12),
            function ($attribute, $value, $fail): void {
                if (strlen($value) > 72) {
                    $fail('The password must be at most 72 bytes.');
                }
            },
        ]]);
        DB::transaction(function () use ($request, $member, $data, $mail): void {
            $account = $this->account($member, true);
            abort_unless(is_string($request->query('version')) && hash_equals($this->version($account), $request->query('version')), 403);
            $account->forceFill(['password' => $data['password'], 'remember_token' => null])->save();
            $account->tokens()->delete();
            $mail->member($account->id, 'Your password was changed', 'Your Tamizhan Matrimony password was changed. If you did not make this change, contact support.', 'Contact support', '/support');
        });
        $request->session()->forget('matrimony.member_token');
        $request->session()->regenerate(true);

        return redirect('/login')->with('success', 'Password updated. Sign in with your new password.');
    }

    public function resendVerification(InternalApi $api, SiteEmails $mail)
    {
        $member = $this->signedInMember($api);
        if (! $member->email_verified_at && Cache::add('mail:verify:'.$member->id, true, now()->addMinute())) {
            $mail->verifyAddress($member);
        }

        return back()->with('success', 'If your email needs verification, we’ll send you a link.');
    }

    public function mobileVerification(InternalApi $api)
    {
        if (! session('matrimony.member_token')) {
            return redirect('/login?next=%2Fverify-member-mobile');
        }

        return response()->view('web.member-mobile-verification', ['member' => $this->signedInMember($api)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function sendMobileVerification(InternalApi $api, MemberMobileVerification $verification, SmsVerification $sms)
    {
        $sent = $verification->send($this->signedInMember($api), $sms);

        return back()->with('success', $sent ? 'A verification code was requested for your mobile number.' : 'A new code was not requested. Check your verification status or try again in a minute.');
    }

    public function confirmMobileVerification(Request $request, InternalApi $api, MemberMobileVerification $verification)
    {
        $member = $this->signedInMember($api);
        $data = $request->validate(['code' => ['required', 'string', 'regex:/\A[0-9]{6}\z/']]);
        $verification->confirm($member, $data['code']);

        return redirect()->route('member.mobile.verify')->with('success', 'Your mobile number is verified.');
    }

    private function signedInMember(InternalApi $api): User
    {
        $result = $api->get('profile/me');
        abort_unless($result['ok'], 403);
        $token = \Laravel\Sanctum\PersonalAccessToken::findToken((string) session('matrimony.member_token'));
        $member = $token?->tokenable;
        abort_unless($member instanceof User && $member->brand_id === $this->brandId(), 403);
        return $member;
    }

    public function verify(Request $request, int $member)
    {
        $account = User::where('brand_id', $this->brandId())->findOrFail($member);
        abort_unless(is_string($request->query('address')) && hash_equals(hash('sha256', $account->email), $request->query('address')), 403);
        if (! $account->email_verified_at) {
            $account->update(['email_verified_at' => now()]);
        }

        return redirect('/login')->with('success', 'Your email address is verified.');
    }

    private function brandId(): int
    {
        return Brand::where('slug', config('matrimony.brand'))->where('active', true)->firstOrFail()->id;
    }

    private function account(int $id, bool $lock = false): User
    {
        $query = User::where('brand_id', $this->brandId())->whereNotNull('email_verified_at');

        return ($lock ? $query->lockForUpdate() : $query)->findOrFail($id);
    }

    private function version(User $member): string
    {
        return hash_hmac('sha256', $member->password.'|'.$member->email, config('app.key'));
    }

    private function form(string $mode, ?string $action = null)
    {
        return response()->view('web.member-password', compact('mode', 'action'))->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'no-store');
    }
}
