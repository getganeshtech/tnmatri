<?php

namespace App\Modules\Profile;

use App\Models\User;
use App\Modules\Search\ProfileDiscovery;
use GdImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class Photos
{
    public const MAX_PHOTOS = 8;

    public function removeForStaff(\App\Filament\StaffUser $staff, Profile $profile, string $photoId): void
    {
        abort_unless($staff->allows('brand_admin', 'moderator') && (int) $staff->brand_id === (int) $profile->brand_id, 403);
        $path = DB::transaction(function () use ($staff, $profile, $photoId) {
            $actor = \App\Filament\StaffUser::query()->where('active', true)->lockForUpdate()->findOrFail($staff->id);
            abort_unless($actor->allows('brand_admin', 'moderator') && (int) $actor->brand_id === (int) $profile->brand_id, 403);
            $photo = Photo::query()->where('brand_id', $profile->brand_id)->where('user_id', $profile->user_id)
                ->where('public_id', $photoId)->lockForUpdate()->firstOrFail();
            $photo->delete();
            DB::table('audit_logs')->insert([
                'brand_id' => $actor->brand_id, 'staff_user_id' => $actor->id,
                'subject_public_id' => $profile->public_id, 'action' => 'photo.staff-removed',
                'created_at' => now(),
            ]);

            return $photo->path;
        }, 3);
        Storage::disk('local')->delete($path);
    }

    public function index(Request $request): JsonResponse
    {
        $photos = Photo::query()->where('user_id', $request->user()->id)->orderByDesc('is_primary')->oldest('id')->get();

        return response()->json(['data' => $photos, 'uploads_available' => extension_loaded('gd')])->header('Cache-Control', 'no-store');
    }

    public function upload(Request $request): JsonResponse
    {
        $data = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=6000,max_height=6000'],
            'visibility' => ['required', Rule::in(['owner', 'members'])],
        ]);
        $photo = $this->store($request->user(), $data['image'], $data['visibility']);

        return response()->json($photo, 201)->header('Cache-Control', 'no-store');
    }

    public function store(User $user, UploadedFile $file, string $visibility): Photo
    {
        abort_unless(extension_loaded('gd'), 503, 'Photo uploads are temporarily unavailable.');
        $payload = $this->normalize($file);
        $publicId = Str::ulid()->toString();
        $path = 'member-photos/'.$user->brand_id.'/'.$publicId.'.jpg';
        $disk = Storage::disk('local');

        try {
            return DB::transaction(function () use ($user, $payload, $publicId, $path, $disk, $visibility) {
                User::query()->lockForUpdate()->findOrFail($user->id);
                abort_if(Photo::query()->where('user_id', $user->id)->count() >= self::MAX_PHOTOS, 409, 'Your gallery has room for up to eight photos.');
                abort_unless($disk->put($path, $payload, ['visibility' => 'private']), 503, 'The photo could not be saved.');

                return Photo::create([
                    'public_id' => $publicId, 'user_id' => $user->id, 'brand_id' => $user->brand_id, 'path' => $path,
                    'visibility' => $visibility, 'status' => $visibility === 'members' ? 'pending' : 'private',
                ]);
            });
        } catch (Throwable $exception) {
            if ($disk->exists($path)) {
                $disk->delete($path);
            }
            throw $exception;
        }

    }

    public function show(Request $request, string $photo, ProfileDiscovery $discovery): Response
    {
        $viewer = $request->user();
        $record = Photo::query()->where('brand_id', $viewer->brand_id)->where('public_id', $photo)->firstOrFail();
        if ((int) $record->user_id !== (int) $viewer->id) {
            abort_unless($viewer->profile?->status === 'approved' && $record->visibility === 'members' && $record->status === 'approved'
                && $discovery->visibleTo($viewer)->where('profiles.user_id', $record->user_id)->exists(), 404);
        }

        return response($record->bytes(), 200, [
            'Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function staffPreview(Request $request, string $photo): Response
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof \App\Filament\StaffUser && $staff->allows('brand_admin', 'moderator'), 403);
        $record = Photo::query()->where('brand_id', $staff->brand_id)->where('visibility', 'members')
            ->where('status', 'pending')->where('public_id', $photo)->firstOrFail();

        return response($record->bytes(), 200, [
            'Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function remove(Request $request, string $photo): Response
    {
        $user = $request->user();
        $path = DB::transaction(function () use ($user, $photo) {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $record = Photo::query()->where('user_id', $user->id)->where('public_id', $photo)->lockForUpdate()->firstOrFail();
            $record->delete();

            return $record->path;
        }, 3);
        Storage::disk('local')->delete($path);

        return response()->noContent();
    }

    public function primary(Request $request, string $photo): Response
    {
        $user = $request->user();
        DB::transaction(function () use ($user, $photo): void {
            User::query()->lockForUpdate()->findOrFail($user->id);
            $gallery = Photo::query()->where('user_id', $user->id)->where('brand_id', $user->brand_id);
            $selected = (clone $gallery)->where('public_id', $photo)->firstOrFail();
            abort_unless($selected->visibility === 'members' && in_array($selected->status, ['pending', 'approved'], true), 422, 'Choose a photo shared with approved members.');
            (clone $gallery)->whereKeyNot($selected->id)->where('is_primary', true)->update(['is_primary' => false]);
            $selected->forceFill(['is_primary' => true])->save();
        }, 3);

        return response()->noContent();
    }

    private function normalize(UploadedFile $file): string
    {
        $size = @getimagesize($file->getPathname());
        abort_if(! $size || $size[0] * $size[1] > 16000000, 422, 'This photo is too large in pixels. Resize it to 16 megapixels or less.');
        $source = @imagecreatefromstring($file->get());
        abort_if($source === false, 422, 'The image could not be decoded.');
        $width = imagesx($source);
        $height = imagesy($source);
        $ratio = min(1, 1000 / max($width, $height));
        $image = imagecreatetruecolor(max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio)));
        abort_if($image === false, 503);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagecopyresampled($image, $source, 0, 0, 0, 0, imagesx($image), imagesy($image), $width, $height);
        $this->watermark($image);

        ob_start();
        try {
            abort_unless(imagejpeg($image, null, 86), 503);

            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    private function watermark(GdImage $image): void
    {
        $text = 'TNMATRI.COM';
        $width = imagesx($image);
        $height = imagesy($image);
        $font = resource_path('fonts/Poppins-SemiBold.ttf');
        $size = min(28, $width * .037, $height * .055);
        $box = $size >= 8 && function_exists('imagettfbbox') && is_readable($font)
            ? imagettfbbox($size, 0, $font, $text)
            : false;

        if ($box !== false) {
            $textWidth = $box[2] - $box[0];
            $textHeight = $box[1] - $box[7];
            $padding = max(3, (int) round($size * .40));
            $margin = max(4, (int) round($size * .55));
            $left = $width - $textWidth - 4 * $padding - $margin;
            $top = $height - $textHeight - 2 * $padding - $margin;
            $background = imagecolorallocatealpha($image, 47, 16, 37, 35);
            imagefilledrectangle($image, $left, $top, $width - $margin - 1, $height - $margin - 1, $background);
            imagefilledrectangle($image, $left, $top, $left + max(1, (int) ($padding / 3)), $height - $margin - 1, imagecolorallocate($image, 232, 182, 117));
            imagettftext($image, $size, 0, $left + 2 * $padding - $box[0], $top + $padding - $box[7], imagecolorallocate($image, 255, 246, 237), $font, $text);

            return;
        }

        $label = imagecreatetruecolor(78, 14);
        imagefill($label, 0, 0, imagecolorallocate($label, 65, 24, 52));
        imagefilledrectangle($label, 0, 0, 1, 13, imagecolorallocate($label, 232, 182, 117));
        imagestring($label, 2, 7, 1, $text, imagecolorallocate($label, 255, 246, 237));
        $scale = min(1, $width / 86, $height / 22);
        $labelWidth = max(1, (int) round(78 * $scale));
        $labelHeight = max(1, (int) round(14 * $scale));
        $margin = (int) floor(4 * $scale);
        imagecopyresampled($image, $label, $width - $labelWidth - $margin, $height - $labelHeight - $margin, 0, 0, $labelWidth, $labelHeight, 78, 14);
    }
}
