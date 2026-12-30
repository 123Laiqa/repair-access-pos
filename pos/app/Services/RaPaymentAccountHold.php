<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Two shops were found with another business's Stripe account saved in their settings (product owner,
 * 30 Dec 2026). They may not create a live payment anywhere, on the main website, test website, till or
 * a payment link, until the saved keys are confirmed as the shop's own account.
 *
 * This only refuses NEW payments. Refunds, payment checks and reading an existing payment go through
 * RaStripePaymentService::clientForShop(), which is not held.
 */
final class RaPaymentAccountHold
{
    public const SHOPS = [26, 27];

    public static function held(int $shop, string $mode = 'live'): bool
    {
        if ($mode !== 'live' || !in_array($shop, self::SHOPS, true)) return false;
        try {
            // A protected review, or the owner's own confirmation bound to the exact saved keys.
            $pin = config('ra_postcode.reviewed_merchants', [])[$shop] ?? RaOwnerMerchant::pin($shop);
            if (!is_array($pin) || !RaTestwebPaymentReview::uniquePin($shop, $pin)) return true;
            $keys = DB::table('ra_stripe_settings')->where('mode', 'live');
            $pk = (string) (clone $keys)->where('ra_shop_id', $shop)->value('publishable_key');
            return $pk === '' || !hash_equals($pin['pk_sha256'], hash('sha256', $pk))
                || (clone $keys)->where('ra_shop_id', '<>', $shop)->where('publishable_key', $pk)->exists();
        } catch (\Throwable) {
            return true;
        }
    }
}
