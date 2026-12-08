<?php

namespace App\Modules\Brand;

use App\Modules\CMS\MailSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveBrand
{
    public function handle(Request $request, Closure $next): Response
    {
        $slug = $request->header('X-Matrimony-Brand');
        abort_unless(is_string($slug) && preg_match('/\A[a-z0-9-]{1,60}\z/', $slug), 404);

        $brand = Brand::query()->where('slug', $slug)->where('active', true)->firstOrFail();
        $request->attributes->set(Brand::class, $brand);
        app(MailSettings::class)->apply($brand);

        return $next($request);
    }
}
