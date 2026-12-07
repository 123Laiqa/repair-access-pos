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
        if ($feature !== null && !($user->ra_shop_id && RaShopFeatures::allows((int)$user->ra_shop_id, $feature))) {
            // POS-02 wind-down: with Trade or Corporate switched off, existing jobs stay readable and workable;
            // only starting new work is refused. VAT off keeps viewing, refuses changes (tax keeps applying).
            if ($user->ra_shop_id && self::windDownAllows($feature, $request, $path, (int) $user->ra_shop_id)) return $next($request);
            abort(403, $feature === 'retail-vat' ? 'VAT controls are switched off in Manage Features. Your saved tax settings still apply.'
                : 'This feature is not enabled for your shop.');
        }
        return $next($request);
    }

    private static function windDownAllows(string $feature, Request $request, string $path, int $shop): bool
    {
        $entitled = RaShopFeatures::states($shop)[$feature]['entitled'] ?? false;
        if (!$entitled) return false; // outside the plan: fully closed
        $read = in_array($request->method(), ['GET', 'HEAD'], true);
        return match ($feature) {
            'retail-trade' => (bool) preg_match('#^/pos/trade/(jobs(/\d+(/.*)?)?|notifications(/\d+/read)?|operations-report)$#', $path)
                && ($read || preg_match('#^/pos/trade/(jobs/\d+/|notifications/\d+/read)#', $path)),
            'retail-corporate' => $read ? !str_ends_with($path, '/create')
                : (bool) preg_match('#^/pos/corporate/(batches/\d+/|finance-register/\d+/handover|followups/\d+/complete|reminders/\d+/ack)#', $path),
            'retail-vat' => $read,
            default => false,
        };
    }
}
