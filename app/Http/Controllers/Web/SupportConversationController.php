<?php

namespace App\Http\Controllers\Web;

use App\Modules\Brand\Brand;
use App\Modules\Notification\SiteEmails;
use App\Modules\Support\Ticket;
use App\Modules\Support\Tickets;
use App\Services\Web\InternalApi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SupportConversationController
{
    private const GUEST_COOKIE = 'matrimony_support_guest';

    public function guest(Request $request)
    {
        $token = $request->cookie(self::GUEST_COOKIE);
        $newVisitor = ! is_string($token) || $token === '';
        $tickets = $newVisitor ? [] : $this->guestTickets($request);
        $response = response()->view('web.support-guest', compact('tickets'))->header('Cache-Control', 'private, no-store');

        return $newVisitor
            ? $response->withCookie(cookie(self::GUEST_COOKIE, Str::random(48), 43200, '/', null, app()->isProduction() || $request->isSecure(), true, false, 'lax'))
            : $response;
    }

    public function start(Request $request, SiteEmails $mail)
    {
        $data = $request->validate(Tickets::conversationRules());
        $brand = $this->brandId();
        $ticket = Ticket::create($data + ['brand_id' => $brand, 'public_id' => (string) Str::ulid(),
            'guest_session_hash' => $this->guestHash($request)]);

        $mail->staff($brand, ['support', 'brand_admin'], 'New guest support conversation · '.$ticket->public_id,
            'A website visitor sent a message. Open the support queue to reply.', 'Open support queue', '/admin/tickets');

        return redirect(route('support.guest').'#support-conversations')->with('success', 'Message sent to support.');
    }

    public function reply(Request $request, string $ticket)
    {
        $body = $request->validate(['body' => ['required', 'string', 'max:3000']])['body'];
        DB::transaction(function () use ($request, $ticket, $body): void {
            $case = $this->guestQuery($request)->where('public_id', $ticket)->lockForUpdate()->firstOrFail();
            $case->recordCustomerReply($body);
        }, 3);

        return redirect(route('support.guest').'#thread-'.$ticket)->with('success', 'Message sent to support.');
    }

    public function guestTranscripts(Request $request)
    {
        return response()->view('web.support-transcripts', ['tickets' => $this->guestTickets($request)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function memberTranscripts(Request $request, InternalApi $api)
    {
        abort_unless($request->session()->has('matrimony.member_token'), 401);
        $result = $api->get('support/tickets');
        abort_unless($result['ok'], $result['status']);

        return response()->view('web.support-transcripts', ['tickets' => $result['data']['data'] ?? []])
            ->header('Cache-Control', 'private, no-store');
    }

    private function guestTickets(Request $request): array
    {
        return $this->guestQuery($request)->with('messages')->latest('updated_at')->latest('id')->limit(50)->get()->toArray();
    }

    private function guestQuery(Request $request): Builder
    {
        return Ticket::query()->where('brand_id', $this->brandId())->whereNull('user_id')
            ->where('guest_session_hash', $this->guestHash($request));
    }

    private function guestHash(Request $request): string
    {
        $token = $request->cookie(self::GUEST_COOKIE);
        abort_unless(is_string($token) && preg_match('/\A[A-Za-z0-9]{48}\z/', $token), 404);

        return hash('sha256', $token);
    }

    private function brandId(): int
    {
        return Brand::where('slug', config('matrimony.brand'))->where('active', true)->firstOrFail()->id;
    }
}
