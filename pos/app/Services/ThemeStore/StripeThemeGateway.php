<?php

namespace App\Services\ThemeStore;

use App\Services\RaPlatformBilling;
use App\Services\RaPlatformStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stripe Checkout on Repair Access's own Stripe account (Super Admin → Platform Stripe keys).
 * Test keys work whenever RA_THEME_GATEWAY=stripe. Live keys also need RA_THEME_LIVE_PAYMENTS=true, the product
 * owner's go-ahead for live charging. The order is fulfilled only from a signed webhook or a server-side check
 * with Stripe, and only when the amount and currency match the order.
 */
final class StripeThemeGateway implements ThemeCheckoutGateway
{
    public function __construct(private RaPlatformBilling $billing) {}

    /** 'test', 'live' or null when theme payments may not use the platform key. */
    public static function mode(RaPlatformBilling $billing): ?string
    {
        if (RaPlatformStore::$stripeFactory) return 'test';
        $secret = $billing->secret();
        if (!is_string($secret)) return null;
        $mode = $billing->settings()->mode;
        if ($mode === 'test' && preg_match('/^(sk|rk)_test_/', $secret)) return 'test';
        if ($mode === 'live' && preg_match('/^(sk|rk)_live_/', $secret) && config('ra_storefront_themes.live_payments')) return 'live';
        return null;
    }

    public function name(): string
    {
        return 'stripe_'.(self::mode($this->billing) ?? 'off');
    }

    private function client(): object
    {
        if (!self::mode($this->billing)) throw ValidationException::withMessages(['theme' => 'Card payments for themes are not switched on yet.']);
        return $this->billing->client();
    }

    public function start(object $order): array
    {
        $lines = [];
        if ($order->licence_pence > 0) $lines[] = ['quantity' => 1, 'price_data' => ['currency' => 'gbp', 'unit_amount' => (int) $order->licence_pence,
            'product_data' => ['name' => 'Website licence (one-off, includes one standard design)']]];
        if ($order->theme_pence > 0) $lines[] = ['quantity' => 1, 'price_data' => ['currency' => 'gbp', 'unit_amount' => (int) $order->theme_pence,
            'product_data' => ['name' => 'Website design: '.$order->theme_slug]]];
        // Stripe keeps a Checkout page open for at least 30 minutes; the design hold is set to match.
        $expires = now()->addMinutes(max(31, (int) config('ra_storefront_themes.hold_minutes', 30)));
        $email = DB::table('ra_shops')->where('id', $order->ra_shop_id)->value('contact_email');
        $meta = ['ra_theme_order' => (string) $order->id, 'ra_shop_id' => (string) $order->ra_shop_id];
        $session = $this->client()->checkout->sessions->create(array_filter([
            'mode' => 'payment', 'line_items' => $lines, 'currency' => 'gbp', 'client_reference_id' => 'theme-'.$order->id, 'metadata' => $meta,
            'payment_intent_data' => ['metadata' => $meta], 'customer_email' => $email ?: null, 'expires_at' => $expires->getTimestamp(),
            'success_url' => route('ra.website.themes.return', ['order' => $order->id]).'&ref={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('ra.website.themes.return', ['order' => $order->id, 'cancelled' => 1]),
        ], fn ($v) => $v !== null), ['idempotency_key' => 'ra-theme-order-'.$order->id]);
        return ['ref' => (string) $session->id, 'url' => (string) $session->url, 'expires_at' => $expires];
    }

    public function lookup(string $ref): ?array
    {
        $s = $this->client()->checkout->sessions->retrieve($ref, []);
        $a = is_array($s) ? $s : $s->toArray();
        return self::fromSession($a);
    }

    /** Normalises a Checkout Session (from the API or a webhook). */
    public static function fromSession(array $a): array
    {
        $status = ($a['payment_status'] ?? '') === 'paid' ? 'paid' : (($a['status'] ?? '') === 'expired' ? 'failed' : 'open');
        if (strtolower((string) ($a['currency'] ?? 'gbp')) !== 'gbp') $status = 'mismatch';
        $pi = $a['payment_intent'] ?? null;
        return ['status' => $status, 'payment_ref' => is_array($pi) ? ($pi['id'] ?? null) : $pi, 'amount' => isset($a['amount_total']) ? (int) $a['amount_total'] : null];
    }

    public function refund(object $order): string
    {
        if (!$order->payment_ref) throw ValidationException::withMessages(['refund' => 'This order has no Stripe payment to refund.']);
        $r = $this->client()->refunds->create(['payment_intent' => $order->payment_ref, 'metadata' => ['ra_theme_order' => (string) $order->id]],
            ['idempotency_key' => 'ra-theme-refund-'.$order->id]);
        return (string) $r->id;
    }
}
