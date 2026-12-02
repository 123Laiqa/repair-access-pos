<?php

namespace App\Http\Middleware;

use App\Support\RaShopFeatures;
use Closure;
use Illuminate\Http\Request;

final class RaRequireShopFeature
{
    public function handle(Request $request, Closure $next, string $feature)
    {
        $shop = $request->user()?->ra_shop_id;
        abort_unless($shop && RaShopFeatures::allows((int) $shop, $feature), 403, 'This feature is turned off for this shop.');
        return $next($request);
    }
}
