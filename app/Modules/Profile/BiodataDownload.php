<?php

namespace App\Modules\Profile;

use App\Filament\Resources\ProfileDirectoryResource;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Dompdf\Dompdf;

class BiodataDownload
{
    public function staff(string $code, Biodata $biodata): Response
    {
        abort_unless(ProfileDirectoryResource::canViewAny(), 403);
        $record = ProfileDirectoryResource::getEloquentQuery()->where('profile_code', $code)->firstOrFail();
        ProfileDirectoryResource::authorizeView($record);

        return $this->download($record, $biodata, 'Matrimony Staff · Internal staff copy', staff: true);
    }

    public function member(Request $request, Biodata $biodata): Response
    {
        $record = $request->user()->profile()->firstOrFail();
        abort_unless($record->profile_code, 404);

        return $this->download($record, $biodata, 'Matrimony biodata');
    }

    public function peer(Request $request, string $profile, \App\Modules\Search\ProfileDiscovery $discovery, \App\Modules\Subscription\Entitlements $entitlements, Biodata $biodata): Response
    {
        $user = $request->user();
        abort_unless($user->profile?->status === 'approved', 403);
        abort_unless($entitlements->membership($user->id), 409, 'Downloading a full profile with contact details is available to paid members.');
        $candidate = $discovery->visibleTo($user)->byReference($profile)->firstOrFail();

        return $this->download($candidate, $biodata, 'Matrimony member copy');
    }

    private function download(Profile $profile, Biodata $biodata, string $copyLabel, bool $staff = false): Response
    {
        $details = $biodata->details($profile, staff: $staff);
        $pdf = new Dompdf(['isRemoteEnabled' => false, 'allowedProtocols' => ['data://' => []]]);
        $pdf->setPaper('A4');
        $pdf->loadHtml(view('filament.profile-biodata-pdf', $details + compact('copyLabel'))->render(), 'UTF-8');
        $pdf->render();

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$profile->profile_code.'-Biodata-A4.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
