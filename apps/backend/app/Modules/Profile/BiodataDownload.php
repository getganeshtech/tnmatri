<?php

namespace App\Modules\Profile;

use App\Filament\Resources\ProfileDirectoryResource;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

class BiodataDownload
{
    public function staff(string $code, Biodata $biodata): Response
    {
        abort_unless(ProfileDirectoryResource::canViewAny(), 403);
        $record = ProfileDirectoryResource::getEloquentQuery()->where('profile_code', $code)->firstOrFail();
        ProfileDirectoryResource::authorizeView($record);

        return $this->download($record, $biodata, 'Matrimony Staff · Internal staff copy');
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

    private function download(Profile $profile, Biodata $biodata, string $copyLabel): Response
    {
        $configured = config('matrimony.pdf_chromium');
        $chrome = $configured ?: (new ExecutableFinder)->find('chromium');
        if (! $chrome && PHP_OS_FAMILY === 'Windows') {
            $chrome = 'C:/Program Files/Google/Chrome/Application/chrome.exe';
        }
        abort_unless($chrome && is_file($chrome), 503, 'The biodata PDF renderer is unavailable.');

        $dir = storage_path('app/private/biodata-'.Str::uuid());
        $pdfPath = $dir.'/biodata.pdf';
        $htmlPath = $dir.'/biodata.html';
        $htmlUrl = (PHP_OS_FAMILY === 'Windows' ? 'file:///' : 'file://')
            .str_replace(['%2F', '%3A'], ['/', ':'], rawurlencode(str_replace('\\', '/', $htmlPath)));
        $details = $biodata->details($profile);
        $styles = File::get(public_path('css/filament/filament/app.css'))."\n".File::get(public_path('css/admin-profile.css'));
        $font = File::glob(public_path('fonts/filament/filament/inter/inter-latin-wght-normal-*.woff2'))[0] ?? null;
        if ($font) {
            $encoded = base64_encode(File::get($font));
            $styles .= "@font-face{font-family:Inter;src:url(data:font/woff2;base64,{$encoded}) format('woff2');font-weight:100 900}"
                .':root{--font-family:Inter;font-family:Inter,sans-serif}';
        }
        try {
            File::makeDirectory($dir, 0700, true);
            foreach ([1, 0.84, 0.72] as $scale) {
                File::delete($pdfPath);
                File::put($htmlPath, view('filament.profile-biodata-pdf', $details + compact('styles', 'scale', 'copyLabel'))->render());
                $process = new Process([
                    $chrome, '--headless=new', '--disable-gpu', '--disable-background-networking', '--no-first-run',
                    '--no-pdf-header-footer', '--user-data-dir='.$dir.'/browser', '--print-to-pdf='.$pdfPath, $htmlUrl,
                ]);
                $process->setTimeout(12);
                $process->mustRun();
                $pdf = File::get($pdfPath);
                if (str_starts_with($pdf, '%PDF-') && preg_match_all('/\/Type\s*\/Page\b/', $pdf) === 1) {
                    return response($pdf, 200, [
                        'Content-Type' => 'application/pdf',
                        'Content-Disposition' => 'attachment; filename="'.$profile->profile_code.'-Biodata-A4.pdf"',
                        'Cache-Control' => 'private, no-store',
                    ]);
                }
            }
        } catch (Throwable $exception) {
            report($exception);
        } finally {
            File::deleteDirectory($dir);
        }

        abort(503, 'The one-page biodata could not be generated.');
    }
}
