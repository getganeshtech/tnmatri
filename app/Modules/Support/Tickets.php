<?php

namespace App\Modules\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class Tickets
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $tickets = Ticket::query()->where('user_id', $user->id)->where('brand_id', $user->brand_id)
            ->with('messages')->latest('updated_at')->latest('id')->limit(50)->get();

        return response()->json(['data' => $tickets])->header('Cache-Control', 'no-store');
    }

    public function reply(Request $request, string $ticket): JsonResponse
    {
        $body = $request->validate(['body' => ['required', 'string', 'max:3000']])['body'];
        $user = $request->user();
        DB::transaction(function () use ($user, $ticket, $body): void {
            $case = Ticket::where('brand_id', $user->brand_id)->where('user_id', $user->id)
                ->where('public_id', $ticket)->lockForUpdate()->firstOrFail();
            $case->recordCustomerReply($body);
        }, 3);

        return response()->json(['status' => 'open'], 201)->header('Cache-Control', 'no-store');
    }

    public function create(Request $request): JsonResponse
    {
        $data = $request->validate(self::conversationRules());
        $user = $request->user();
        $ticket = Ticket::create($data + ['public_id' => Str::ulid()->toString(), 'brand_id' => $user->brand_id, 'user_id' => $user->id]);
        $mail = app(\App\Modules\Notification\SiteEmails::class);
        $mail->member($user->id, 'Support request received · '.$ticket->public_id, 'We received your request. We’ll email you when the support team replies.', 'View my support requests', '/support');
        $mail->staff($user->brand_id, ['support', 'brand_admin'], 'New support ticket · '.$ticket->public_id, 'A member submitted a support request. Open the support queue to read it and respond.', 'Open support queue', '/admin/tickets');

        return response()->json($ticket, 201)->header('Cache-Control', 'no-store');
    }

    public static function conversationRules(): array
    {
        return [
            'topic' => ['required', Rule::in(['account', 'billing', 'safety', 'general'])],
            'subject' => ['required', 'string', 'max:100'],
            'body' => ['required', 'string', 'max:3000'],
        ];
    }
}
