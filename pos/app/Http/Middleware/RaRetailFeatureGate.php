<?php
namespace App\Http\Middleware;

use App\Support\RaRetailFeatureMap;
use App\Support\RaShopFeatures;
use Closure;
use Illuminate\Http\Request;

/** Shop/plan feature gate; separate from the existing role, branch and tenant guards. */
final class RaRetailFeatureGate
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (!$user || ($user->ra_role ?? null) === 'super_admin') return $next($request);
        $path = '/'.trim($request->path(), '/');
        $feature = $path === '/pos/catalog' && $request->query('tab') === 'intakes'
            ? 'retail-buyback' : RaRetailFeatureMap::key($path);
        if ($path === '/pos/checkout' && $request->query('channel') === 'accessories' &&
            !RaShopFeatures::allows((int)$user->ra_shop_id, 'retail-accessories')) {
            abort(403, 'Accessories checkout is not enabled for this shop.');
        }
        if ($feature !== null) {
            abort_unless($user->ra_shop_id && RaShopFeatures::allows((int)$user->ra_shop_id, $feature),
                403, 'This feature is not enabled for your shop.');
        }
        return $next($request);
    }
}
