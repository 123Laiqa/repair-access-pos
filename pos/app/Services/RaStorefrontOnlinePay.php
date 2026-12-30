<?php

namespace App\Services;

use App\Support\RaStaffPortalOrigin;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiErrorException;

/**
 * Retail website checkout (owner, 21 Dec 2026): after a website basket order is placed, the customer is sent to
 * Stripe's hosted payment page on the shop's OWN Stripe account (keys from Payment settings). Stripe shows the
 * methods the shop has switched on in its Stripe Dashboard (card, Apple Pay, Google Pay, Klarna, ...).
 *
 * The order itself is created exactly as before (stock reserved at submission). Paying online only marks it paid;
 * an abandoned payment leaves the usual pay-at-store order. Only Stripe's own answer, read with the shop's secret
 * key, can mark an order paid. Trade orders (on account) never come through here.
 *
 * Off unless RA_STRIPE_WEBSITE_CHECKOUT=true, the shop's Stripe online checkout is enabled, and the shop has a
 * Stripe method switched on for Buy under Website > Payments.
 */
class RaStorefrontOnlinePay
{
    public function __construct(private RaStripePaymentService $stripe, private RaPaymentMethods $methods) {}

    public function available(int $shop): bool
    {
        if (RaTestwebPaymentReview::signed($shop)) return false; // Only the merchant-verified checkout may create sessions here.
        if (!(bool) config('ra_stripe.website_checkout')) return false;
        try {
            if (!$this->stripe->creationAvailable($shop)) return false;
            return array_intersect($this->methods->eligible($shop, 'buy'), RaPaymentMethods::STRIPE_METHODS) !== [];
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function mode(): string
    {
        return (string) config('ra_stripe.mode', 'test');
    }

    private function row(int $shop, string $ref, bool $lock = false): ?object
    {
        $q = StorefrontRequests::table()->where('ra_shop_id', $shop)->where('reference', $ref)->where('kind', 'buy');
        return $lock ? $q->lockForUpdate()->first() : $q->first();
    }

    private static function details(object $row): array
    {
        return json_decode($row->details, true, 512, JSON_THROW_ON_ERROR);
    }

    /** Stripe hosted payment URL for a pending website basket order, or null (the order stays pay at store). */
    public function start(int $shop, string $ref): ?string
    {
        if (!$this->available($shop)) return null;
        $origin = 'https://'.RaStaffPortalOrigin::publicHost();
        $host = parse_url($origin, PHP_URL_HOST);
        if (!is_string($host) || $host === '' || !preg_match('/^[a-z0-9.-]+$/i', $host)) return null;
        try {
            $row = $this->row($shop, $ref);
            if (!$row || $row->status !== 'pending' || (int) $row->total_pence < 30) return null;
            $op = self::details($row)['online_payment'] ?? null;
            if (isset(self::details($row)['retail_payment'])) return null;
            if (($op['status'] ?? null) === 'paid') return null;
            $client = $this->stripe->clientForShop($shop, $this->mode());
            if (!empty($op['session_id']) && ($op['mode'] ?? null) === $this->mode()) {
                $existing = $client->checkout->sessions->retrieve($op['session_id']);
                if ($existing->status === 'open' && $existing->payment_status === 'unpaid' && $this->trustedUrl($existing->url)) return $existing->url;
                if ($existing->payment_status === 'paid') { $this->confirm($shop, $op['session_id']); return null; }
            }
            $attempt = (int) ($op['attempt'] ?? 0) + 1;
            if ($attempt > 5) return null;
            $meta = ['ra_shop_id' => (string) $shop, 'ra_storefront_request_id' => (string) $row->id, 'ra_reference' => $row->reference];
            $back = $origin.'/shop-paid.php?ref='.rawurlencode($row->reference);
            $params = [
                'mode' => 'payment',
                // No payment_method_types: Stripe shows the methods switched on in the shop's own Dashboard, or the shop's
                // own website choice (payment_method_configuration, see RaWebsiteWallets).
                'line_items' => [['quantity' => 1, 'price_data' => ['currency' => 'gbp', 'unit_amount' => (int) $row->total_pence,
                    'product_data' => ['name' => 'Order '.$row->reference]]]],
                'client_reference_id' => 'storefront-'.$row->id,
                'customer_email' => $row->customer_email,
                'metadata' => $meta, 'payment_intent_data' => ['metadata' => $meta],
                'success_url' => $back.'&session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => $back.'&cancelled=1',
                'expires_at' => now()->addMinutes(max(35, $this->stripe->linkMinutes($shop)))->getTimestamp(),
            ];
            $key = 'ra-web-'.$this->mode().'-'.$shop.'-'.$row->id.'-'.$attempt;
            $config = app(RaWebsiteWallets::class)->configFor($shop);
            try {
                $session = $client->checkout->sessions->create($params + ($config ? ['payment_method_configuration' => $config] : []), ['idempotency_key' => $key.($config ? '-w' : '')]);
            } catch (\Stripe\Exception\InvalidRequestException $e) {
                // The wallet choice was removed in Stripe: the customer can still pay with the shop's usual methods.
                if (!$config || !str_contains((string) $e->getStripeParam(), 'payment_method_configuration')) throw $e;
                report($e);
                $session = $client->checkout->sessions->create($params, ['idempotency_key' => $key]);
            }
            if (!$this->trustedUrl($session->url) || !is_string($session->id)) return null;
            DB::transaction(function () use ($shop, $ref, $session, $attempt) {
                $locked = $this->row($shop, $ref, true);
                if (!$locked) return;
                $d = self::details($locked);
                if (($d['online_payment']['status'] ?? null) === 'paid') return;
                $d['online_payment'] = ['status' => 'pending', 'mode' => $this->mode(), 'session_id' => $session->id, 'attempt' => $attempt];
                StorefrontRequests::table()->where('id', $locked->id)->update(['details' => json_encode($d, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
            }, 3);
            return $session->url;
        } catch (ApiErrorException | ValidationException $e) {
            report($e);
            return null;
        }
    }

    private function trustedUrl(mixed $url): bool
    {
        $u = is_string($url) ? parse_url($url) : false;
        return $u && ($u['scheme'] ?? '') === 'https' && ($u['host'] ?? '') === 'checkout.stripe.com' && !isset($u['user']) && !isset($u['port']);
    }

    /**
     * Ask Stripe about a session saved on this shop's order and mark the order paid when Stripe says so.
     * Returns paid, pending or unknown. Repeated calls (return page, refresh, webhook) mark it once.
     */
    public function confirm(int $shop, string $sessionId): string
    {
        if (!preg_match('/^cs_(test|live)_[A-Za-z0-9]+$/D', $sessionId)) return 'unknown';
        $row = StorefrontRequests::table()->where('ra_shop_id', $shop)->where('kind', 'buy')
            ->where('details', 'like', '%'.$sessionId.'%')->first();
        if (!$row || (self::details($row)['online_payment']['session_id'] ?? null) !== $sessionId) return 'unknown';
        $op = self::details($row)['online_payment'];
        if (!empty($op['pilot'])) return app(RaCollectionOnlinePay::class)->confirm($shop,$sessionId,$row->reference);
        if (($op['status'] ?? null) === 'paid') return 'paid';
        $mode = (string) ($op['mode'] ?? '');
        try {
            /** @var Session $s */
            $s = $this->stripe->clientForShop($shop, $mode)->checkout->sessions->retrieve($sessionId);
        } catch (ApiErrorException | ValidationException $e) {
            return 'unknown';
        }
        $intent = is_string($s->payment_intent) ? $s->payment_intent : ($s->payment_intent->id ?? null);
        $matches = $s->id === $sessionId && $s->mode === 'payment' && $s->livemode === ($mode === 'live')
            && $s->currency === 'gbp' && $s->amount_total === (int) $row->total_pence
            && $s->client_reference_id === 'storefront-'.$row->id
            && ($s->metadata->ra_shop_id ?? null) === (string) $shop
            && ($s->metadata->ra_storefront_request_id ?? null) === (string) $row->id;
        if (!$matches) return 'unknown';
        if (!($s->status === 'complete' && $s->payment_status === 'paid')) return 'pending';
        $marked = DB::transaction(function () use ($row, $sessionId, $intent, $s) {
            $locked = StorefrontRequests::table()->where('id', $row->id)->lockForUpdate()->first();
            $d = self::details($locked);
            if (($d['online_payment']['status'] ?? null) === 'paid' || ($d['online_payment']['session_id'] ?? null) !== $sessionId) return false;
            $d['online_payment'] = array_merge($d['online_payment'], ['status' => 'paid', 'payment_intent' => $intent,
                'amount_pence' => (int) $s->amount_total, 'paid_at' => now()->toIso8601String()]);
            StorefrontRequests::table()->where('id', $locked->id)->update(['details' => json_encode($d, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $locked->ra_shop_id, 'action' => 'storefront.paid_online',
                'details' => json_encode(['reference' => $locked->reference, 'amount_pence' => (int) $s->amount_total]),
                'created_at' => now(), 'updated_at' => now()]);
            return true;
        }, 3);
        // Only the call that marked the order paid sends the customer's "payment received" email, so it goes once.
        if ($marked) StorefrontRequests::email(StorefrontRequests::table()->where('id', $row->id)->first(), false, true);
        return 'paid';
    }

    public static function paidOnline(object $row): bool
    {
        $d = json_decode((string) $row->details, true);
        return is_array($d) && ($d['online_payment']['status'] ?? null) === 'paid';
    }
}
