<?php

namespace App\Modules\CMS;

use App\Modules\Brand\Brand;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EmailSubscriptions
{
    public function __invoke(Request $request): Response
    {
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:190']]);

        DB::table('email_subscriptions')->upsert([
            'brand_id' => $request->attributes->get(Brand::class)->id,
            'email' => Str::lower($data['email']),
            'subscribed_at' => now(),
        ], ['brand_id', 'email'], ['email']);

        return response()->noContent();
    }
}
