<?php

namespace App\Modules\Support;

use App\Filament\StaffUser;
use App\Modules\Brand\Brand;
use App\Modules\Notification\Inbox;
use App\Modules\Profile\Profile;
use Illuminate\Support\Facades\DB;

class CaseReview
{
    public function reply(StaffUser $staff, int $ticket, string $reply): void
    {
        $this->resolve($staff, $ticket, $reply, 'ticket');
    }

    public function resolveReport(StaffUser $staff, int $report, string $outcome, bool $suspend = false): void
    {
        $this->resolve($staff, $report, $outcome, 'report', $suspend);
    }

    public function setTicketStatus(StaffUser $staff, int $id, string $status): void
    {
        abort_unless(in_array($status, ['open', 'closed'], true), 422);
        DB::transaction(function () use ($staff, $id, $status): void {
            $actor = StaffUser::query()->lockForUpdate()->find($staff->id);
            abort_unless($actor?->allows('support', 'brand_admin'), 403);
            $case = Ticket::where('brand_id', $actor->brand_id)->lockForUpdate()->findOrFail($id);
            if ($case->status === $status) {
                return;
            }
            abort_if($status === 'open' && $case->status !== 'closed', 409);
            $case->update(['status' => $status]);
            DB::table('audit_logs')->insert([
                'brand_id' => $actor->brand_id, 'staff_user_id' => $actor->id, 'subject_public_id' => $case->public_id,
                'action' => $status === 'closed' ? 'ticket.closed' : 'ticket.reopened', 'created_at' => now(),
            ]);
        }, 3);
    }

    private function resolve(StaffUser $user, int $id, string $text, string $type, bool $suspend = false): void
    {
        abort_if(trim($text) === '' || mb_strlen($text) > 3000, 422);
        DB::transaction(function () use ($user, $id, $text, $type, $suspend) {
            $report = $type === 'report';
            $actor = StaffUser::query()->where('active', true)->whereIn('role', [$report ? 'moderator' : 'support', 'brand_admin'])
                ->lockForUpdate()->find($user->id);
            abort_unless($actor && Brand::query()->whereKey($actor->brand_id)->where('active', true)->exists(), 403);
            $query = $report ? Report::query() : Ticket::query();
            $case = $query->where('brand_id', $actor->brand_id)->lockForUpdate()->findOrFail($id);
            abort_unless(in_array($case->status, $report ? ['open'] : ['open', 'answered'], true), 409);
            if (! $report) {
                $case->preserveLegacyReply();
                $case->messages()->create(['sender' => 'support', 'body' => $text]);
            }
            $case->update([
                $report ? 'outcome' : 'reply' => $text,
                'status' => $report ? 'resolved' : 'answered',
                'staff_user_id' => $actor->id,
            ]);
            if (! $report && $case->user_id !== null) {
                app(Inbox::class)->record($case->user_id, 'support_reply', $case->public_id);
                app(\App\Modules\Notification\SiteEmails::class)->member($case->user_id, 'New support reply · '.$case->public_id,
                    'Our support team replied to your request. Sign in to read the reply.', 'Read the support reply', '/support');
            }
            if ($report && $suspend) {
                $profile = Profile::where('brand_id', $actor->brand_id)->lockForUpdate()->findOrFail($case->subject_id);
                if (! in_array($profile->status, ['blocked', 'deleted', 'suspended'], true)) {
                    $profile->forceFill([
                        'status' => 'suspended', 'restricted_from' => $profile->status, 'reviewed_at' => null,
                    ])->save();
                    DB::table('audit_logs')->insert([
                        'brand_id' => $actor->brand_id, 'staff_user_id' => $actor->id, 'subject_public_id' => $profile->public_id,
                        'action' => 'profile.suspended', 'created_at' => now(),
                    ]);
                }
            }
            DB::table('audit_logs')->insert([
                'brand_id' => $actor->brand_id, 'staff_user_id' => $actor->id, 'subject_public_id' => $case->public_id,
                'action' => $type.'.'.$case->status, 'created_at' => now(),
            ]);
        }, 3);
    }
}
