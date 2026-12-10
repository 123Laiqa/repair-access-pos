<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Staging-only preview address for a shop's storefront package: /storefront-preview/{shop}-{signature}/. */
final class RaStorefrontPreview
{
    public const PACKAGE = 'phonelabs-v4';

    public static function enabled(): bool
    {
        return (bool) config('ra_website_home.preview_enabled');
    }

    public static function token(int $shop): string
    {
        return $shop.'-'.substr(hash_hmac('sha256', 'storefront-preview|'.$shop, (string) config('app.key')), 0, 32);
    }

    public static function url(int $shop): string
    {
        return url('/storefront-preview/'.self::token($shop)).'/';
    }

    /** Shop id for a valid token of an approved shop, else null. */
    public static function shop(string $token): ?int
    {
        if (!preg_match('/^([0-9]{1,10})-([a-f0-9]{32})$/', $token, $m)) return null;
        $shop = (int) $m[1];
        if (!hash_equals(self::token($shop), $token)) return null;
        return DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists() ? $shop : null;
    }
}
