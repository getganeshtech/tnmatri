<?php

namespace App\Modules\Brand;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordMemberActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (($user = $request->user()) instanceof User && $user->tokenCan('member')) {
            User::query()->whereKey($user->id)->update(['last_active_at' => now()]);
        }

        return $response;
    }
}
