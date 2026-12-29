<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Stripe\StripeClient;
use Stripe\Webhook;

/**
 * Websites and apps that shops buy from Repair Access: a one-off setup fee plus a yearly maintenance fee,
 * paid by card through Repair Access's own Stripe account. Prices are set by the super admin.
 */
final class RaPlatformStore
{
    public static ?\Closure $stripeFactory = null;

    private function stripe(): object
    {
        if (\App\Support\TestCopy::here()) \App\Support\TestCopy::stop(auth()->user()->ra_shop_id, 'stripe');
        if (self::$stripeFactory) return (self::$stripeFactory)();
        $secret = app(RaPlatformBilling::class)->secret();
        if (!$secret) throw ValidationException::withMessages(['store' => 'Online payments for the store are not set up yet. Please contact Repair Access.']);
        return new StripeClient($secret);
    }

    /** True when Soft Access's own Stripe account is configured (agency/platform billing, separate from shop checkout). */
    public function ready(): bool
    {
        return self::$stripeFactory !== null || app(RaPlatformBilling::class)->secret() !== null;
    }

    /** Business Growth Centre: one monthly subscription for the accepted agreement's priced lines. */
    public function growthCheckout(object $agreement, string $successUrl, string $cancelUrl): string
    {
        $lines = array_values(array_filter(json_decode($agreement->lines, true), fn ($l) => !$l['quote_only']));
        abort_if(!$lines, 422);
        $items = array_map(fn ($l) => ['quantity' => 1, 'price_data' => ['currency' => 'gbp', 'unit_amount' => (int) $l['price_pence'], 'recurring' => ['interval' => 'month'],
            'product_data' => ['name' => $l['service_name'] . ' — ' . $l['mode_name']]]], $lines);
        $meta = ['ra_growth_agreement_id' => (string) $agreement->id, 'ra_shop_id' => (string) $agreement->ra_shop_id];
        $session = $this->stripe()->checkout->sessions->create(['mode' => 'subscription', 'line_items' => $items, 'success_url' => $successUrl, 'cancel_url' => $cancelUrl,
            'client_reference_id' => 'growth-' . $agreement->id, 'metadata' => $meta, 'subscription_data' => ['metadata' => $meta]],
            ['idempotency_key' => $agreement->idempotency_key]);
        DB::table('ra_growth_agreements')->where('id', $agreement->id)->update(['stripe_session_id' => $session->id, 'updated_at' => now()]);
        return $session->url;
    }

    public function products(bool $activeOnly = true)
    {
        return DB::table('ra_platform_products')->when($activeOnly, fn ($q) => $q->where('active', 1))->orderBy('sort')->get();
    }

    public function subscriptions(int $shop)
    {
        return DB::table('ra_platform_subscriptions')->where('ra_shop_id', $shop)->orderByDesc('id')->get()->keyBy('ra_platform_product_id');
    }

    public function updateProduct(int $id, int $actor, array $data): void
    {
        $n = DB::table('ra_platform_products')->where('id', $id)->update(['name' => $data['name'], 'description' => $data['description'] ?? null,
            'setup_fee_pence' => (int) round(((float) $data['setup_fee']) * 100), 'annual_fee_pence' => (int) round(((float) $data['annual_fee']) * 100),
            'active' => !empty($data['active']), 'updated_at' => now()]);
        abort_unless($n === 1, 404);
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => null, 'action' => 'platform.product_updated',
            'details' => json_encode(['product_id' => $id] + $data), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Start a Stripe Checkout: annual fee as a yearly subscription, setup fee charged once on the first invoice. */
    public function checkout(int $shop, int $actor, int $productId, string $successUrl, string $cancelUrl): string
    {
        $product = DB::table('ra_platform_products')->where('id', $productId)->where('active', 1)->first();
        abort_unless($product, 404);
        $mode = \Illuminate\Support\Facades\Schema::hasColumn('ra_shops', 'business_mode') ? (DB::table('ra_shops')->where('id', $shop)->value('business_mode') ?: 'retail') : 'retail';
        if ($mode !== 'both' && $product->audience !== $mode) throw ValidationException::withMessages(['store' => 'This product is for '.$product->audience.' businesses.']);
        if ($product->annual_fee_pence < 1 && $product->setup_fee_pence < 1) throw ValidationException::withMessages(['store' => 'This product has no price yet.']);
        $active = DB::table('ra_platform_subscriptions')->where('ra_shop_id', $shop)->where('ra_platform_product_id', $productId)->whereIn('status', ['active', 'past_due'])->exists();
        if ($active) throw ValidationException::withMessages(['store' => 'You already have this product.']);
        if (RaKeepFree::on()) {
            // Keep it free: the product is switched on now and nothing is charged.
            $id = DB::table('ra_platform_subscriptions')->insertGetId(['ra_shop_id' => $shop, 'ra_platform_product_id' => $productId, 'status' => 'active',
                'setup_fee_pence' => 0, 'annual_fee_pence' => 0, 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
            RaKeepFree::audit($shop, $actor, 'platform.free_while_testing', ['subscription' => $id, 'product' => $productId]);
            return $successUrl;
        }
        $shopRow = DB::table('ra_shops')->where('id', $shop)->first(['name', 'contact_email']);
        $id = DB::table('ra_platform_subscriptions')->insertGetId(['ra_shop_id' => $shop, 'ra_platform_product_id' => $productId, 'status' => 'pending',
            'setup_fee_pence' => $product->setup_fee_pence, 'annual_fee_pence' => $product->annual_fee_pence, 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        $lines = [];
        if ($product->annual_fee_pence > 0) {
            $lines[] = ['quantity' => 1, 'price_data' => ['currency' => 'gbp', 'unit_amount' => (int) $product->annual_fee_pence,
                'recurring' => ['interval' => 'year'], 'product_data' => ['name' => $product->name.' — yearly maintenance']]];
        }
        if ($product->setup_fee_pence > 0) {
            $lines[] = ['quantity' => 1, 'price_data' => ['currency' => 'gbp', 'unit_amount' => (int) $product->setup_fee_pence,
                'product_data' => ['name' => $product->name.' — one-off setup']]];
        }
        $meta = ['ra_platform_subscription_id' => (string) $id, 'ra_shop_id' => (string) $shop];
        $params = ['mode' => $product->annual_fee_pence > 0 ? 'subscription' : 'payment', 'line_items' => $lines, 'success_url' => $successUrl, 'cancel_url' => $cancelUrl,
            'client_reference_id' => (string) $id, 'metadata' => $meta, 'customer_email' => $shopRow->contact_email ?? null];
        if ($params['mode'] === 'subscription') $params['subscription_data'] = ['metadata' => $meta];
        $session = $this->stripe()->checkout->sessions->create(array_filter($params, fn ($v) => $v !== null));
        DB::table('ra_platform_subscriptions')->where('id', $id)->update(['stripe_session_id' => $session->id, 'updated_at' => now()]);
        return (string) $session->url;
    }

    /** Stripe webhook for the platform account. Verifies the signature, then updates the shop's purchase. */
    public function webhook(string $body, string $signature): void
    {
        $secret = app(RaPlatformBilling::class)->webhookSecret();
        abort_unless($secret, 503);
        try {
            $event = Webhook::constructEvent($body, $signature, $secret, 300);
        } catch (\Throwable) {
            abort(400, 'Invalid signature');
        }
        $this->handle($event->type, $event->data->object->toArray());
    }

    public function handle(string $type, array $object): void
    {
        if (app(RaPlatformBilling::class)->handleWebhook($type, $object)) return;
        if (RaDirectDebit::enabled() && app(RaDirectDebit::class)->handleWebhook($type, $object)) return;
        // Theme Store orders (website licence and designs). Repeats change nothing.
        if (RaThemeStore::stripeWebhook($type, $object)) return;
        // Free-trial card saved (Checkout "setup" mode). Re-checked with Stripe; repeats give the same single shop.
        if ($type === 'checkout.session.completed' && ($object['mode'] ?? '') === 'setup' && is_string($object['metadata']['ra_trial_signup'] ?? null)) {
            if (RaTrialSignup::enabled()) app(RaTrialSignup::class)->confirmAndProvision($object['metadata']['ra_trial_signup'], (string) ($object['id'] ?? ''));
            return;
        }
        // Plan payments confirmed or failed later by the bank (advance_v2 subscriptions). Repeats change nothing.
        if (in_array($type, ['payment_intent.succeeded', 'payment_intent.payment_failed'], true) && is_string($object['metadata']['ra_plan_charge'] ?? null)) {
            if (RaTrialBilling::enabled()) app(RaSubscriptions::class)->callback((string) ($object['id'] ?? ''), $type === 'payment_intent.succeeded' ? 'succeeded' : 'failed');
            return;
        }
        if ($this->handleGrowth($type, $object)) return;
        if ($type === 'checkout.session.completed') {
            $id = (int) ($object['metadata']['ra_platform_subscription_id'] ?? $object['client_reference_id'] ?? 0);
            $row = DB::table('ra_platform_subscriptions')->where('id', $id)->where('stripe_session_id', $object['id'] ?? '')->first();
            if (!$row || ($object['payment_status'] ?? '') !== 'paid') return;
            DB::table('ra_platform_subscriptions')->where('id', $id)->update(['status' => 'active', 'stripe_subscription_id' => $object['subscription'] ?? null,
                'stripe_customer_id' => $object['customer'] ?? null, 'current_period_end' => $row->annual_fee_pence > 0 ? now()->addYear() : null, 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $row->ra_shop_id, 'action' => 'platform.purchased',
                'details' => json_encode(['subscription_id' => $id]), 'created_at' => now(), 'updated_at' => now()]);
            return;
        }
        $subscriptionId = $object['subscription'] ?? ($type === 'customer.subscription.deleted' || $type === 'customer.subscription.updated' ? ($object['id'] ?? null) : null);
        if (!$subscriptionId) return;
        $row = DB::table('ra_platform_subscriptions')->where('stripe_subscription_id', $subscriptionId)->first();
        if (!$row) return;
        $update = match ($type) {
            'invoice.paid' => ['status' => 'active', 'current_period_end' => isset($object['lines']['data'][0]['period']['end']) ? date('Y-m-d H:i:s', (int) $object['lines']['data'][0]['period']['end']) : now()->addYear()],
            'invoice.payment_failed' => ['status' => 'past_due'],
            'customer.subscription.deleted' => ['status' => 'cancelled'],
            'customer.subscription.updated' => in_array($object['status'] ?? '', ['active', 'past_due', 'canceled', 'unpaid'], true)
                ? ['status' => ($object['status'] === 'canceled' ? 'cancelled' : ($object['status'] === 'unpaid' ? 'past_due' : $object['status']))] : [],
            default => [],
        };
        if ($update) DB::table('ra_platform_subscriptions')->where('id', $row->id)->update($update + ['updated_at' => now()]);
    }

    /** Growth agreements: verified Stripe events move the agreement; replays change nothing twice. */
    private function handleGrowth(string $type, array $object): bool
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('ra_growth_agreements')) return false;
        if ($type === 'checkout.session.completed' && isset($object['metadata']['ra_growth_agreement_id'])) {
            $row = DB::table('ra_growth_agreements')->where('id', (int) $object['metadata']['ra_growth_agreement_id'])->where('stripe_session_id', $object['id'] ?? '')->first();
            if ($row && ($object['payment_status'] ?? '') === 'paid' && $row->status !== 'active') {
                DB::table('ra_growth_agreements')->where('id', $row->id)->update(['status' => 'active', 'stripe_subscription_id' => $object['subscription'] ?? null, 'crm_status' => 'pending', 'updated_at' => now()]);
                DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $row->ra_shop_id, 'action' => 'growth.paid', 'details' => json_encode(['agreement' => $row->id]), 'created_at' => now(), 'updated_at' => now()]);
            }
            return true;
        }
        $sub = $object['subscription'] ?? (str_starts_with($type, 'customer.subscription.') ? ($object['id'] ?? null) : null);
        if (!$sub) return false;
        $row = DB::table('ra_growth_agreements')->where('stripe_subscription_id', $sub)->first();
        if (!$row) return false;
        $status = match ($type) {
            'invoice.paid' => 'active', 'invoice.payment_failed' => 'payment_failed', 'customer.subscription.deleted' => 'cancelled',
            'customer.subscription.updated' => ['active' => 'active', 'past_due' => 'payment_failed', 'unpaid' => 'payment_failed', 'canceled' => 'cancelled'][$object['status'] ?? ''] ?? null,
            default => null,
        };
        if ($status && $status !== $row->status) DB::table('ra_growth_agreements')->where('id', $row->id)->update(['status' => $status, 'crm_status' => 'pending', 'updated_at' => now()]);
        return true;
    }
}
