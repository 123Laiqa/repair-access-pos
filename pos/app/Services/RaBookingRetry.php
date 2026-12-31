<?php

namespace App\Services;

use App\Services\AgentPro\EvaVoice;
use App\Support\{RaDedicatedStorefront, RaStaffPortalOrigin, StorefrontTenant};

/**
 * A booking that got no proper answer (the hosting's visitor check, a lost connection). The page keeps the details and tries again
 * with the same key, which StorefrontRequests already answers with the same booking. This adds the page's part, and one question
 * for a customer who changed something before trying again: did the first one arrive after all?
 */
final class RaBookingRetry
{
    private const PAGE = 'async function submitShopRequest('; // the page booking-retry.js knows

    public static function on(int $shop): bool
    {
        $host = (string) StorefrontTenant::domain();
        $site = RaStaffPortalOrigin::site();
        return EvaVoice::named((string) config('ra_booking_retry.shops'), $shop) && RaCollectionRollout::isTestweb($host)
            && StorefrontTenant::bound() && StorefrontTenant::shop() === $shop && $site && $site->host === $host && (int) $site->ra_shop_id === $shop
            && $site->status === 'active' && $site->storefront_enabled && !($site->preview_only ?? false) && request()->getHost() === $host
            && request()->attributes->get(RaDedicatedStorefront::ORIGIN) === true && request()->attributes->get(RaDedicatedStorefront::CUSTOMER) === true;
    }

    public static function page(string $html, int $shop, string $nonce): string
    {
        if (!str_contains($html, self::PAGE) || ($at = strripos($html, '</body>')) === false || !self::on($shop)) return $html;
        return substr_replace($html, '<script nonce="'.$nonce.'">'.file_get_contents(resource_path('views/ra/website/booking-retry.js')).'</script>', $at, 0);
    }

    /** The key is a random secret only the browser tab that sent the booking knows. A payment still open is not a booking yet. */
    public static function state(int $shop, mixed $key): array
    {
        if (!is_string($key) || !preg_match('/^[a-f0-9]{8}(-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $key)) return ['found' => false];
        $row = StorefrontRequests::table()->where('ra_shop_id', $shop)->where('request_key', $key)->first(['reference', 'status']);
        if (!$row || $row->status === 'cancelled') return ['found' => false];
        return $row->status === 'awaiting_payment' ? ['found' => false, 'waiting' => true] : ['found' => true, 'ref' => $row->reference];
    }
}
