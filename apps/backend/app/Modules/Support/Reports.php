<?php

namespace App\Modules\Support;

use App\Modules\Profile\Profile;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class Reports
{
    public function create(Request $request, string $profile): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(['impersonation', 'harassment', 'payment_request', 'inappropriate_content', 'other'])],
            'details' => ['nullable', 'string', 'max:1500'],
        ]);
        $user = $request->user();
        abort_unless($user->profile?->status === 'approved', 403);
        $subject = Profile::query()->where('brand_id', $user->brand_id)->byReference($profile)
            ->where('user_id', '!=', $user->id)->firstOrFail();
        $isConnected = DB::table('interests')->where('brand_id', $user->brand_id)
            ->where('pair_low', min($user->id, $subject->user_id))->where('pair_high', max($user->id, $subject->user_id))->exists();
        abort_unless(($subject->status === 'approved' && $subject->discoverable) || $isConnected, 404);

        $id = Str::ulid()->toString();
        try {
            DB::table('reports')->insert([
                'public_id' => $id, 'brand_id' => $user->brand_id, 'reporter_id' => $user->id, 'subject_id' => $subject->id,
                'reason' => $data['reason'], 'details' => filled($data['details'] ?? null) ? Crypt::encryptString($data['details']) : null,
                'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'You have already reported this profile for that reason. Use support to provide any new details.');
        }

        return response()->json(['id' => $id, 'status' => 'open'], 201);
    }
}
