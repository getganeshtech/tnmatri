<?php

namespace App\Modules\Brand;

use App\Modules\Profile\Profile;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class RequireBrandMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $brand = $request->attributes->get(Brand::class);
        $user = $request->user();
        abort_unless(
            (int) $user->brand_id === (int) $brand->id
                && $user->currentAccessToken() instanceof PersonalAccessToken
                && $user->tokenCan('member'),
            403
        );
        abort_if(in_array($user->profile?->status, Profile::STAFF_LOCKED, true), 401);

        return $next($request);
    }
}
