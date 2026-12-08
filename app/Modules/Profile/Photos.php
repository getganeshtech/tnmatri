<?php

namespace App\Modules\Profile;

use App\Models\User;
use App\Modules\Search\ProfileDiscovery;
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
    public function index(Request $request): JsonResponse
    {
        $photos = Photo::query()->where('user_id', $request->user()->id)->oldest('id')->get();

        return response()->json(['data' => $photos, 'uploads_available' => extension_loaded('gd')])->header('Cache-Control', 'no-store');
    }

    public function upload(Request $request): JsonResponse
    {
        abort_unless(extension_loaded('gd'), 503, 'Photo uploads are temporarily unavailable.');
        $data = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', 'dimensions:max_width=2800,max_height=2800'],
            'visibility' => ['required', Rule::in(['owner', 'members'])],
        ]);
        $user = $request->user();
        $payload = $this->normalize($data['image']);
        $publicId = Str::ulid()->toString();
        $path = 'member-photos/'.$user->brand_id.'/'.$publicId.'.jpg';
        $disk = Storage::disk('local');

        try {
            $photo = DB::transaction(function () use ($user, $payload, $publicId, $path, $disk, $data) {
                User::query()->lockForUpdate()->findOrFail($user->id);
                abort_if(Photo::query()->where('user_id', $user->id)->count() >= 4, 409, 'Your gallery has room for up to four photos.');
                abort_unless($disk->put($path, $payload, ['visibility' => 'private']), 503, 'The photo could not be saved.');

                return Photo::create([
                    'public_id' => $publicId, 'user_id' => $user->id, 'brand_id' => $user->brand_id, 'path' => $path,
                    'visibility' => $data['visibility'], 'status' => $data['visibility'] === 'members' ? 'pending' : 'private',
                ]);
            });
        } catch (Throwable $exception) {
            if ($disk->exists($path)) {
                $disk->delete($path);
            }
            throw $exception;
        }

        return response()->json($photo, 201)->header('Cache-Control', 'no-store');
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

    private function normalize(UploadedFile $file): string
    {
        $source = @imagecreatefromstring($file->get());
        abort_if($source === false, 422, 'The image could not be decoded.');
        $width = imagesx($source);
        $height = imagesy($source);
        $ratio = min(1, 1000 / max($width, $height));
        $image = imagecreatetruecolor(max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio)));
        abort_if($image === false, 503);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagecopyresampled($image, $source, 0, 0, 0, 0, imagesx($image), imagesy($image), $width, $height);

        ob_start();
        try {
            abort_unless(imagejpeg($image, null, 86), 503);

            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
