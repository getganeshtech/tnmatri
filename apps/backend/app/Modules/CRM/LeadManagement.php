<?php

namespace App\Modules\CRM;

use App\Filament\StaffUser;
use App\Models\User;
use App\Modules\Brand\Brand;
use App\Modules\Search\ProfileDiscovery;
use Closure;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class LeadManagement
{
    public function assign(StaffUser $actor, int $lead, int $managerId): void
    {
        $this->mutate($actor, $lead, 'assigned', function (Lead $case, StaffUser $staff) use ($managerId) {
            abort_unless($staff->allows('brand_admin'), 403);
            $manager = StaffUser::where('brand_id', $staff->brand_id)->where('role', 'relationship_manager')
                ->where('active', true)->findOrFail($managerId);
            $case->update(['assigned_to' => $manager->id, 'status' => 'assigned']);
        });
    }

    public function followUp(StaffUser $actor, int $lead, string $status, string $note): void
    {
        abort_unless(in_array($status, ['contacted', 'follow_up', 'offer', 'closed'], true) && filled(trim($note)) && mb_strlen($note) <= 1500, 422);
        $this->mutate($actor, $lead, $status, function (Lead $case, StaffUser $staff) use ($status, $note) {
            DB::table('follow_ups')->insert([
                'lead_id' => $case->id, 'staff_user_id' => $staff->id, 'status' => $status, 'note' => Crypt::encryptString(trim($note)),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $case->update(['status' => $status]);
        });
    }

    public function curate(StaffUser $actor, int $lead, string $publicId, ProfileDiscovery $discovery): void
    {
        $this->mutate($actor, $lead, 'curated', function (Lead $case, StaffUser $staff) use ($publicId, $discovery) {
            $member = User::where('brand_id', $case->brand_id)->findOrFail($case->user_id);
            abort_unless($member->profile?->status === 'approved', 409, 'The member’s profile is unavailable.');
            $profile = $discovery->visibleTo($member)->byReference($publicId)->firstOrFail();
            DB::table('curated_profiles')->upsert([
                'lead_id' => $case->id, 'profile_id' => $profile->id, 'staff_user_id' => $staff->id, 'created_at' => now(),
            ], ['lead_id', 'profile_id'], ['profile_id']);
        });
    }

    private function mutate(StaffUser $actor, int $lead, string $action, Closure $update): void
    {
        DB::transaction(function () use ($actor, $lead, $action, $update) {
            $staff = StaffUser::where('active', true)->whereIn('role', ['brand_admin', 'relationship_manager'])
                ->lockForUpdate()->find($actor->id);
            abort_unless($staff && Brand::whereKey($staff->brand_id)->where('active', true)->exists(), 403);
            $case = Lead::where('brand_id', $staff->brand_id)->whereNotNull('consent_at')->lockForUpdate()->findOrFail($lead);
            abort_unless($staff->allows('brand_admin') || (int) $case->assigned_to === (int) $staff->id, 403);
            $update($case, $staff);
            DB::table('audit_logs')->insert([
                'brand_id' => $staff->brand_id, 'staff_user_id' => $staff->id, 'subject_public_id' => $case->public_id,
                'action' => 'crm.'.$action, 'created_at' => now(),
            ]);
        }, 3);
    }
}
