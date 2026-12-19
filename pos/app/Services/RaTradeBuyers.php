<?php

namespace App\Services;

use App\Http\Controllers\RaMarketAccountController;
use App\Http\Controllers\StorefrontAccountController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trade POS: app prices for approved trade accounts only.
 *
 * Off by default, so existing app catalogues are unchanged. When a shop switches it on, the app catalogue and
 * app orders use the website price for everyone except a signed-in account the owner has approved as a trade
 * buyer. Public website responses never carry app or trade prices either way.
 */
final class RaTradeBuyers
{
    public static function tradeOnly(int $shop): bool
    {
        if (!Schema::hasTable('ra_shop_trade_settings') || !Schema::hasColumn('ra_shop_trade_settings', 'app_prices_trade_only')) return false;
        return (bool) DB::table('ra_shop_trade_settings')->where('ra_shop_id', $shop)->value('app_prices_trade_only');
    }

    /** Who may see trade prices on the shop's trade websites. Unset means approved accounts only, as before. */
    public const PRICE_ACCESS = [
        'approved' => 'Sign up, sign in and my approval',
        'signed_in' => 'Sign up and sign in is enough',
        'open' => 'Anyone, no sign-in needed',
    ];

    public static function websitePriceAccess(int $shop): string
    {
        if (!Schema::hasTable('ra_shop_trade_settings') || !Schema::hasColumn('ra_shop_trade_settings', 'website_price_access')) return 'approved';
        $v = DB::table('ra_shop_trade_settings')->where('ra_shop_id', $shop)->value('website_price_access');
        return isset(self::PRICE_ACCESS[$v]) ? $v : 'approved';
    }

    /** The signed-in storefront account for this shop on the current request, if any. */
    public static function account(int $shop): ?object
    {
        $request = request();
        if (!$request || !$request->hasSession()) return null;
        $id = $request->session()->get(StorefrontAccountController::ACCOUNT);
        $own = $id ? DB::table('ra_storefront_accounts')->where('ra_shop_id', $shop)->where('id', $id)->whereNotNull('verified_at')->first() : null;
        if ($own || !$request->attributes->get('market_seller')) return $own;
        $market = RaMarketAccountController::customer($request);
        return $market ? DB::table('ra_storefront_accounts')->where('ra_shop_id', $shop)->where('email', $market->email)->whereNotNull('verified_at')->first() : null;
    }

    public static function isApproved(int $shop, ?object $account): bool
    {
        return $account && DB::table('ra_trade_buyer_accounts')->where('ra_shop_id', $shop)
            ->where('storefront_account_id', $account->id)->where('status', 'approved')->exists();
    }

    public static function appPricesAllowed(int $shop): bool
    {
        return !self::tradeOnly($shop) || self::isApproved($shop, self::account($shop));
    }
}
