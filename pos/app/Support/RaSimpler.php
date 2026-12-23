<?php

namespace App\Support;

use App\Models\User;
use App\Services\RaShopLayouts;

/**
 * "Simpler screens" (owner, 23 Dec 2026: "15 pos usability fixes for our default overview").
 * On only for a shop that switched it on and works in the default layout; every other shop and layout keeps its screens.
 * It changes what is shown first, never who may do what.
 */
final class RaSimpler
{
    public const KEY = 'simpler-screens';

    public static function on(?User $u = null): bool
    {
        $u ??= auth()->user();
        if (!$u || !$u->ra_shop_id || $u->ra_role === 'super_admin') return false;
        $shop = (int) $u->ra_shop_id;
        $bag = request()->attributes;
        if (!$bag->has('ra-simpler-'.$shop)) $bag->set('ra-simpler-'.$shop, RaShopFeatures::allows($shop, self::KEY) && RaShopLayouts::key($shop) === 'standard');
        return $bag->get('ra-simpler-'.$shop);
    }
}
