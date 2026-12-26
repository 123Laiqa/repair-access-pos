<?php

namespace App\Services;

use App\Services\ThemeStore\{SimulatedThemeGateway, StripeThemeGateway, ThemeCheckoutGateway};
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Theme Store (approved brief 16 Dec 2026), on top of the Theme Shop.
 * - One website licence per shop (£850 by payment, or a free Super Admin grant). It includes one standard design.
 * - Each theme has a price set by Super Admin; 0 means a standard design. A premium first design adds its price;
 *   a later switch costs the new design's price only, never a second licence.
 * - During checkout the design is held for this shop for a short time. A failed or abandoned payment releases it.
 * - A paid event (once, however often it is repeated) issues the licence, sells the design to the shop and installs it
 *   on the shop's own subdomain. The shop's main website is not changed: going live there is a separate owner action.
 */
final class RaThemeStore
{
    public static ?ThemeCheckoutGateway $gateway = null;

    public static function enabled(): bool
    {
        return RaThemeShop::enabled() && (bool) config('ra_storefront_themes.store_enabled') && Schema::hasTable('ra_theme_orders');
    }

    /** True while paid checkout is closed on this server, so no payment page (real or simulated) can be opened. */
    public static function purchasesClosed(): bool
    {
        return !self::$gateway && config('ra_storefront_themes.gateway') === 'off';
    }

    public static function gateway(): ThemeCheckoutGateway
    {
        if (self::$gateway) return self::$gateway;
        return match (config('ra_storefront_themes.gateway')) {
            'simulated' => new SimulatedThemeGateway,
            // Stripe on the platform account: test keys any time, live keys only with RA_THEME_LIVE_PAYMENTS=true.
            'stripe' => new StripeThemeGateway(app(RaPlatformBilling::class)),
            default => abort(503, 'Theme payments are not available.'),
        };
    }

    private static function fail(string $message, string $field = 'theme'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private static function audit(?int $shop, ?int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details),
            'created_at' => now(), 'updated_at' => now()]);
    }

    // ---------- Prices and licences ----------

    /** Set price in pence (premium designs only use it). */
    public static function price(string $slug): int
    {
        return (int) DB::table('ra_theme_prices')->where('slug', $slug)->value('price_pence');
    }

    /** Standard designs are included (£0); premium designs cost their set price. */
    public static function tier(array $t): string
    {
        $set = Schema::hasColumn('ra_theme_prices', 'tier') ? DB::table('ra_theme_prices')->where('slug', $t['slug'])->value('tier') : null;
        return in_array($set, ['standard', 'premium'], true) ? $set : ($t['tier'] ?? 'standard');
    }

    /** What the design itself costs: 0 for standard; the set price for premium (null when no price is set yet). */
    public static function designPrice(array $t): ?int
    {
        if (self::tier($t) === 'standard') return 0;
        $p = self::price($t['slug']);
        return $p > 0 ? $p : null;
    }

    private static function tierOf(string $slug): ?string
    {
        foreach (RaStorefrontThemes::all() as $t) if ($t['slug'] === $slug) return self::tier($t);
        return null;
    }

    /** slug => ['tier' => .., 'price' => pence|null] for the gallery. */
    public static function prices(): array
    {
        $out = [];
        foreach (RaStorefrontThemes::gallery() as $t) $out[$t['slug']] = ['tier' => self::tier($t), 'price' => self::designPrice($t)];
        return $out;
    }

    public static function setPrice(string $slug, int $pence, int $actor, ?string $tier = null): void
    {
        if (!array_filter(RaStorefrontThemes::all(), fn ($t) => $t['slug'] === $slug)) self::fail('Unknown theme.', 'slug');
        if ($pence < 0 || $pence > 1000000) self::fail('Enter a price from £0 to £10,000.', 'price');
        if ($tier !== null && !in_array($tier, ['standard', 'premium'], true)) self::fail('Choose Standard or Premium.', 'tier');
        if ($tier === 'premium' && $pence === 0) self::fail('Set a price for a premium design.', 'price');
        $before = DB::table('ra_theme_prices')->where('slug', $slug)->first();
        $values = ['price_pence' => $pence, 'updated_by' => $actor, 'updated_at' => now(), 'created_at' => $before->created_at ?? now()];
        if ($tier !== null && Schema::hasColumn('ra_theme_prices', 'tier')) $values['tier'] = $tier;
        DB::table('ra_theme_prices')->updateOrInsert(['slug' => $slug], $values);
        self::audit(null, $actor, 'themes.price_set', ['slug' => $slug, 'before' => (int) ($before->price_pence ?? 0), 'after' => $pence,
            'tier_before' => $before->tier ?? null, 'tier' => $tier]);
    }

    public static function licence(int $shop): ?object
    {
        $get = fn () => DB::table('ra_website_licences')->where('ra_shop_id', $shop)->first();
        return $get() ?? (RaFreeLicences::claim($shop) ? $get() : null);
    }

    /** Super Admin: an existing website customer gets the same licence at no charge. Granting twice changes nothing. */
    public static function grant(int $shop, int $actor, string $note): bool
    {
        if (!DB::table('ra_shops')->where('id', $shop)->exists()) self::fail('Unknown shop.', 'shop');
        $added = DB::table('ra_website_licences')->insertOrIgnore(['ra_shop_id' => $shop, 'source' => 'grant', 'granted_by' => $actor,
            'note' => mb_substr(trim($note), 0, 300), 'amount_pence' => 0, 'created_at' => now(), 'updated_at' => now()]) > 0;
        if ($added) self::audit($shop, $actor, 'themes.licence_granted', ['note' => $note]);
        return $added;
    }

    /** Every design the shop has bought. They all stay reserved for it, and it can switch between them at no charge. */
    public static function ownedSlugs(int $shop): array
    {
        return DB::table('ra_theme_claims')->where('ra_shop_id', $shop)->where('status', 'sold')->pluck('theme_slug')->all();
    }

    /** The design live on the shop's theme site now, if any. */
    public static function active(int $shop): ?string
    {
        $site = DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->where('status', 'installed')->first();
        return $site ? (string) $site->theme_slug : null;
    }

    /** Every amount the shop would pay for this design, shown before it confirms. */
    public static function quote(int $shop, array $t): array
    {
        $licence = self::licence($shop);
        $owned = self::ownedSlugs($shop);
        $tier = self::tier($t);
        $price = self::designPrice($t);
        $base = ['tier' => $tier, 'premium' => $tier === 'premium', 'licence' => (bool) $licence];
        if (in_array($t['slug'], $owned, true)) {
            // Already bought: switching back (or updating the site) is free.
            return $base + ['lines' => [], 'total' => 0, 'kind' => 'same', 'active' => self::active($shop) === $t['slug']];
        }
        if ($price === null) return $base + ['lines' => [], 'total' => 0, 'kind' => 'unavailable'];
        // Direct Debit perk: the shop's first premium design is free (the licence line, if any, still applies).
        $ddFree = $tier === 'premium' && !array_filter($owned, fn ($s) => self::tierOf($s) === 'premium') && RaDirectDebit::perk($shop, 'free_premium_theme');
        if ($ddFree) $price = 0;
        $lines = [];
        if (!$licence) $lines[] = ['label' => 'Website licence (one-off, includes one standard design)', 'pence' => (int) \App\Services\RaCommercialSettings::get('website_price_pence'), 'key' => 'licence'];
        $label = $tier === 'premium' ? ($owned ? 'New premium design: ' : 'Premium design: ').$t['name']
            : ($owned ? 'New standard design: '.$t['name'] : 'Standard design: '.$t['name'].($licence ? '' : ' (included)'));
        $lines[] = ['label' => $label.($ddFree ? ' (free with Direct Debit)' : ''), 'pence' => $price, 'key' => 'theme'];
        return $base + ['lines' => $lines, 'total' => array_sum(array_column($lines, 'pence')), 'kind' => $owned ? 'switch' : 'first'];
    }

    // ---------- Holds ----------

    /** Releases every hold whose checkout ran out of time. */
    public static function expireHolds(): int
    {
        $n = 0;
        $stale = DB::table('ra_theme_orders')->where('status', 'pending')->where('hold_expires_at', '<', now())->pluck('id');
        foreach ($stale as $id) {
            DB::transaction(function () use ($id, &$n) {
                $o = DB::table('ra_theme_orders')->where('id', $id)->lockForUpdate()->first();
                if ($o->status !== 'pending') return;
                DB::table('ra_theme_orders')->where('id', $id)->update(['status' => 'expired', 'updated_at' => now()]);
                DB::table('ra_theme_claims')->where('ra_theme_order_id', $id)->where('status', 'held')->delete();
                $n++;
            });
        }
        return $n;
    }

    /** Who holds or owns a design right now (expired holds do not count). */
    public static function holder(string $slug): ?object
    {
        return DB::table('ra_theme_claims')->where('theme_slug', $slug)
            ->where(fn ($q) => $q->where('status', 'sold')->orWhere('hold_expires_at', '>', now()))->first();
    }

    // ---------- Checkout ----------

    /**
     * Starts buying a design. Returns ['order' => row, 'url' => payment page or null when nothing is owed].
     * Repeating it while a checkout for the same design is open returns that same checkout.
     */
    public static function checkout(int $shop, int $actor, array $t): array
    {
        if ($t['status'] !== 'ready' || !RaStorefrontThemes::allowed($t, $shop) || !RaStorefrontThemes::template($t)) self::fail('That theme is not available yet.');
        self::expireHolds();
        $open = DB::table('ra_theme_orders')->where('ra_shop_id', $shop)->where('theme_slug', $t['slug'])->where('status', 'pending')->first();
        if ($open) return ['order' => $open, 'url' => $open->checkout_url ?? null];
        $quote = self::quote($shop, $t);
        if ($quote['kind'] === 'unavailable') self::fail('This premium design has no price yet. Please try again later.');
        $freeLicence = false;
        if (RaKeepFree::on() && $quote['total'] > 0) {
            $freeLicence = array_sum(array_column(array_filter($quote['lines'], fn ($l) => $l['key'] === 'licence'), 'pence')) > 0;
            // Keep it free: the design is licensed at no cost (the order is recorded at £0).
            self::audit($shop, $actor, 'themes.free_while_testing', ['theme' => $t['slug'], 'price_pence' => $quote['total']]);
            $quote['total'] = 0;
            $quote['lines'] = array_map(fn ($l) => ['pence' => 0] + $l, $quote['lines']);
        }
        if ($quote['kind'] === 'same') {
            self::install($shop, $actor, $t);
            return ['order' => null, 'url' => null];
        }
        // Purchases closed (RA_THEME_GATEWAY=off): browsing, previews, included designs and Super Admin grants still work.
        if ($quote['total'] > 0 && self::purchasesClosed()) self::fail('Theme purchases open soon. Repair Access can add a design to your account in the meantime.');
        // One open checkout per shop: starting another design releases the earlier hold.
        foreach (DB::table('ra_theme_orders')->where('ra_shop_id', $shop)->where('status', 'pending')->pluck('id') as $other) self::cancel((int) $other);
        $holdUntil = now()->addMinutes(max(5, (int) config('ra_storefront_themes.hold_minutes', 30)));
        try {
            $order = DB::transaction(function () use ($shop, $actor, $t, $quote, $holdUntil) {
                // Clear an expired hold on this design (another shop's abandoned checkout) before taking it.
                DB::table('ra_theme_claims')->where('theme_slug', $t['slug'])->where('status', 'held')->where('hold_expires_at', '<=', now())->delete();
                $licence = array_sum(array_column(array_filter($quote['lines'], fn ($l) => $l['key'] === 'licence'), 'pence'));
                $id = DB::table('ra_theme_orders')->insertGetId(['ra_shop_id' => $shop, 'theme_slug' => $t['slug'], 'version' => $t['version'],
                    'licence_pence' => $licence, 'theme_pence' => $quote['total'] - $licence, 'total_pence' => $quote['total'], 'kind' => $quote['kind'],
                    'status' => 'pending', 'hold_expires_at' => $holdUntil, 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
                // The unique design column makes a second shop's hold fail here, even when both click at the same moment.
                DB::table('ra_theme_claims')->insert(['theme_slug' => $t['slug'], 'ra_shop_id' => $shop, 'version' => $t['version'], 'claimed_by' => $actor,
                    'status' => 'held', 'ra_theme_order_id' => $id, 'hold_expires_at' => $holdUntil, 'created_at' => now(), 'updated_at' => now()]);
                self::audit($shop, $actor, 'themes.checkout_started', ['order' => $id, 'theme' => $t['slug'], 'total_pence' => $quote['total']]);
                return DB::table('ra_theme_orders')->where('id', $id)->first();
            });
        } catch (UniqueConstraintViolationException) {
            $h = self::holder($t['slug']);
            self::fail($h && $h->status === 'held' ? 'Another shop is buying this design right now. Try again in a few minutes.' : 'Sorry, this design has just been sold to another shop.');
        }
        if ($order->total_pence === 0) {
            self::fulfil((int) $order->id, $actor);
            // Keep it free: the website licence is recorded as given free (source "free"), so it can be reviewed later.
            if ($freeLicence) DB::table('ra_website_licences')->insertOrIgnore(['ra_shop_id' => $shop, 'source' => 'free', 'ra_theme_order_id' => $order->id,
                'amount_pence' => 0, 'created_at' => now(), 'updated_at' => now()]);
            return ['order' => DB::table('ra_theme_orders')->where('id', $order->id)->first(), 'url' => null];
        }
        $g = self::gateway();
        $start = $g->start($order);
        $update = ['provider' => $g->name(), 'provider_ref' => $start['ref'], 'checkout_url' => $start['url'], 'updated_at' => now()];
        if (isset($start['expires_at'])) {
            // The design stays held for as long as the payment page can still be paid, plus a short margin.
            $until = \Illuminate\Support\Carbon::instance($start['expires_at'])->addMinutes(2);
            $update['hold_expires_at'] = $until;
            DB::table('ra_theme_claims')->where('ra_theme_order_id', $order->id)->where('status', 'held')->update(['hold_expires_at' => $until]);
        }
        DB::table('ra_theme_orders')->where('id', $order->id)->update($update);
        return ['order' => DB::table('ra_theme_orders')->where('id', $order->id)->first(), 'url' => $start['url']];
    }

    /**
     * A payment provider event. Each event id is handled once; a repeat returns 'duplicate' and changes nothing.
     * $type: paid | failed
     */
    public static function paymentEvent(string $eventId, string $ref, string $type, ?int $amount = null, ?string $paymentRef = null): string
    {
        $order = DB::table('ra_theme_orders')->where('provider_ref', $ref)->first();
        if ($order && $type === 'paid' && $amount !== null && $amount !== (int) $order->total_pence) {
            // Recorded separately so it can never block the genuine confirmation of this payment.
            $type = 'amount_mismatch';
            $eventId .= '_mismatch_'.$amount;
        }
        $inserted = DB::table('ra_theme_payment_events')->insertOrIgnore(['provider_event_id' => mb_substr($eventId, 0, 120), 'ra_theme_order_id' => $order?->id,
            'type' => $type, 'outcome' => 'received', 'created_at' => now(), 'updated_at' => now()]);
        if (!$inserted) return 'duplicate';
        if ($order && $paymentRef) DB::table('ra_theme_orders')->where('id', $order->id)->whereNull('payment_ref')->update(['payment_ref' => mb_substr($paymentRef, 0, 120)]);
        if (!$order) $outcome = 'unknown_order';
        elseif ($type === 'amount_mismatch') {
            $outcome = 'amount_mismatch';
            self::audit((int) $order->ra_shop_id, null, 'themes.payment_amount_mismatch', ['order' => $order->id, 'expected' => (int) $order->total_pence, 'received' => $amount]);
        }
        elseif ($type === 'paid') $outcome = self::fulfil((int) $order->id, null, true);
        elseif ($type === 'failed') $outcome = self::failed((int) $order->id);
        else $outcome = 'ignored';
        DB::table('ra_theme_payment_events')->where('provider_event_id', mb_substr($eventId, 0, 120))->update(['outcome' => $outcome, 'updated_at' => now()]);
        return $outcome;
    }

    /** The owner left the checkout: the design goes back to the gallery. */
    public static function cancel(int $orderId): void
    {
        DB::transaction(function () use ($orderId) {
            $o = DB::table('ra_theme_orders')->where('id', $orderId)->lockForUpdate()->first();
            if (!$o || $o->status !== 'pending') return;
            DB::table('ra_theme_orders')->where('id', $o->id)->update(['status' => 'expired', 'updated_at' => now()]);
            DB::table('ra_theme_claims')->where('ra_theme_order_id', $o->id)->where('status', 'held')->delete();
        });
    }

    private static function failed(int $orderId): string
    {
        return DB::transaction(function () use ($orderId) {
            $o = DB::table('ra_theme_orders')->where('id', $orderId)->lockForUpdate()->first();
            if ($o->status !== 'pending') return 'already_'.$o->status;
            DB::table('ra_theme_orders')->where('id', $o->id)->update(['status' => 'failed', 'updated_at' => now()]);
            DB::table('ra_theme_claims')->where('ra_theme_order_id', $o->id)->where('status', 'held')->delete();
            self::audit((int) $o->ra_shop_id, null, 'themes.payment_failed', ['order' => $o->id, 'theme' => $o->theme_slug]);
            return 'released';
        });
    }

    /** Payment confirmed (or nothing owed): licence, design and subdomain install, each exactly once. */
    public static function fulfil(int $orderId, ?int $actor, bool $paid = false): string
    {
        $result = DB::transaction(function () use ($orderId, $actor, $paid) {
            $o = DB::table('ra_theme_orders')->where('id', $orderId)->lockForUpdate()->first();
            if ($o->status === 'paid') return 'already_paid';
            if ($o->status === 'needs_refund') return 'already_needs_refund';
            // A payment confirmed after the hold ran out (or after an earlier failed attempt) still counts if nobody else took the
            // design meanwhile; otherwise the order is marked for a refund and nothing is installed.
            $claim = DB::table('ra_theme_claims')->where('theme_slug', $o->theme_slug)->lockForUpdate()->first();
            if ($claim && ((int) $claim->ra_shop_id !== (int) $o->ra_shop_id || ($claim->status === 'held' && (int) $claim->ra_theme_order_id !== (int) $o->id))) {
                DB::table('ra_theme_orders')->where('id', $o->id)->update(['status' => 'needs_refund', 'paid_at' => $paid ? now() : null, 'updated_at' => now()]);
                self::audit((int) $o->ra_shop_id, $actor, 'themes.paid_design_lost', ['order' => $o->id, 'theme' => $o->theme_slug]);
                return 'needs_refund';
            }
            if ($o->licence_pence > 0) {
                DB::table('ra_website_licences')->insertOrIgnore(['ra_shop_id' => $o->ra_shop_id, 'source' => 'payment', 'ra_theme_order_id' => $o->id,
                    'amount_pence' => $o->licence_pence, 'created_at' => now(), 'updated_at' => now()]);
            }
            // Designs the shop bought before stay reserved for it (owner decision, 16 Dec): it can switch back at no charge.
            if ($claim) {
                DB::table('ra_theme_claims')->where('id', $claim->id)->update(['status' => 'sold', 'hold_expires_at' => null, 'version' => $o->version, 'updated_at' => now()]);
            } else {
                DB::table('ra_theme_claims')->insert(['theme_slug' => $o->theme_slug, 'ra_shop_id' => $o->ra_shop_id, 'version' => $o->version,
                    'claimed_by' => $o->created_by, 'status' => 'sold', 'ra_theme_order_id' => $o->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('ra_theme_orders')->where('id', $o->id)->update(['status' => 'paid', 'paid_at' => now(), 'updated_at' => now()]);
            self::audit((int) $o->ra_shop_id, $actor, 'themes.purchased', ['order' => $o->id, 'theme' => $o->theme_slug, 'total_pence' => (int) $o->total_pence]);
            return 'fulfilled';
        });
        if ($result === 'fulfilled') {
            $o = DB::table('ra_theme_orders')->where('id', $orderId)->first();
            $t = RaStorefrontThemes::find($o->theme_slug, $o->version);
            if ($t) self::install((int) $o->ra_shop_id, (int) $o->created_by, $t);
        }
        return $result;
    }

    // ---------- Stripe ----------

    /** Verified platform-Stripe webhook for a theme order. Returns false when the event is not a theme order. */
    public static function stripeWebhook(string $type, array $object): bool
    {
        if (!isset($object['metadata']['ra_theme_order']) || !Schema::hasTable('ra_theme_orders')) return false;
        $ref = (string) ($object['id'] ?? '');
        $s = StripeThemeGateway::fromSession($object);
        $kind = match ($type) {
            'checkout.session.completed', 'checkout.session.async_payment_succeeded' => $s['status'] === 'paid' ? 'paid' : null,
            'checkout.session.async_payment_failed', 'checkout.session.expired' => 'failed',
            default => null,
        };
        if ($kind) self::paymentEvent('stripe_'.$ref.'_'.$kind, $ref, $kind, $s['amount'], $s['payment_ref']);
        return true;
    }

    /** The owner is back from the payment page: ask the provider directly, in case the webhook has not arrived yet. */
    public static function confirmReturn(int $shop, int $orderId, ?string $ref): string
    {
        $o = DB::table('ra_theme_orders')->where('id', $orderId)->where('ra_shop_id', $shop)->first();
        if (!$o) return 'unknown_order';
        if ($o->status !== 'pending') return $o->status;
        if (!$ref || $ref !== $o->provider_ref) return 'pending';
        $s = self::gateway()->lookup($ref);
        if (!$s) return 'pending';
        if ($s['status'] === 'paid' || $s['status'] === 'failed') {
            self::paymentEvent('stripe_'.$ref.'_'.$s['status'], $ref, $s['status'], $s['amount'], $s['payment_ref']);
        }
        return (string) DB::table('ra_theme_orders')->where('id', $orderId)->value('status');
    }

    /** Super Admin: refund an order that was paid after its design went to another shop. */
    public static function refund(int $orderId, int $actor): string
    {
        $o = DB::table('ra_theme_orders')->where('id', $orderId)->first();
        if (!$o || $o->status !== 'needs_refund') self::fail('Only orders marked Needs refund can be refunded here.', 'refund');
        if ($o->refunded_at) return (string) $o->refund_ref;
        $refundRef = self::gateway()->refund($o);
        DB::table('ra_theme_orders')->where('id', $o->id)->whereNull('refunded_at')->update(['status' => 'refunded', 'refund_ref' => $refundRef, 'refunded_at' => now(), 'updated_at' => now()]);
        self::audit((int) $o->ra_shop_id, $actor, 'themes.refunded', ['order' => $o->id, 'amount_pence' => (int) $o->total_pence, 'refund' => $refundRef]);
        return $refundRef;
    }

    // ---------- Install on the shop's subdomain ----------

    /**
     * Puts the design on the shop's own subdomain with its branding snapshot and connects it to the shop (catalogue,
     * services and branches come from the shop through the storefront contract). Running it again updates the same site.
     * The shop's main website keeps its current design.
     */
    public static function install(int $shop, int $actor, array $t): object
    {
        DB::transaction(function () use ($shop, $actor, $t) {
            $host = RaThemeShop::siteHost($shop);
            $snapshot = json_encode(RaThemeShop::branding($shop));
            $site = DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->lockForUpdate()->first();
            $values = ['theme_slug' => $t['slug'], 'version' => $t['version'], 'branding' => $snapshot, 'status' => 'installed', 'installed_at' => now(), 'updated_at' => now()];
            if ($site) DB::table('ra_theme_sites')->where('id', $site->id)->update($values);
            else DB::table('ra_theme_sites')->insert($values + ['ra_shop_id' => $shop, 'subdomain' => $host, 'created_by' => $actor, 'created_at' => now()]);
            $site = DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->first();
            DB::table('ra_shop_themes')->updateOrInsert(['ra_shop_id' => $shop], ['draft_theme' => $t['slug'], 'draft_version' => $t['version'],
                'updated_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
            // Connect the subdomain to the shop as a storefront address when a sites domain is configured (a real host name).
            if (str_contains((string) $site->subdomain, '.') && Schema::hasTable('ra_frontend_sites') && !$site->frontend_site_id) {
                $existing = DB::table('ra_frontend_sites')->where('host', $site->subdomain)->first();
                if ($existing && (int) $existing->ra_shop_id !== $shop) self::fail('This shop\'s subdomain is already used by another shop. Ask support to rename it.');
                $branch = app(RaWebsiteSettings::class)->mainBranchId($shop)
                    ?? \App\Support\RaPublicBranches::only(DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNull('deleted_at'))->orderBy('id')->value('id');
                // Preview-only until the owner goes live: pages and catalogue show, but no orders or requests are taken there.
                $extra = Schema::hasColumn('ra_frontend_sites', 'preview_only') ? ['preview_only' => true] : [];
                $fid = $existing->id ?? DB::table('ra_frontend_sites')->insertGetId($extra + ['host' => $site->subdomain, 'slug' => \App\Support\RaFrontendSites::slug($site->subdomain),
                    'ra_shop_id' => $shop, 'default_branch_id' => $branch, 'secret' => Crypt::encryptString(\App\Support\RaFrontendSites::newSecret()),
                    'status' => 'active', 'storefront_enabled' => true, 'notes' => 'Theme Store site', 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('ra_theme_sites')->where('id', $site->id)->update(['frontend_site_id' => $fid]);
                \App\Support\RaFrontendSites::forgetInstalled();
            }
            self::audit($shop, $actor, 'themes.installed', ['theme' => $t['slug'], 'version' => $t['version'], 'site' => $site->subdomain]);
        });
        return DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->first();
    }

    private static function marked(string $html, string $slug): string
    {
        return preg_replace_callback('~<head[^>]*>~i', fn ($m) => $m[0].RaWebsiteLive::mark($slug), $html, 1) ?? $html;
    }

    /** Template for a request to the shop's theme subdomain; null elsewhere (the main domain keeps its published design). */
    public static function templateForHost(int $shop, string $host): ?string
    {
        if (!self::enabled()) return null;
        $site = DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->where('status', 'installed')->first();
        // The shop's preview address is the one saved with the theme, or any preview address connected to the shop: a theme
        // installed before (or without) its preview address was recorded must still show there (Top Mobile Repair, 23 Dec 2026).
        if (!$site) {
            // Chosen but not installed yet: the preview address shows it straight away. Nothing is reserved or paid by looking.
            $t = RaWebsiteLive::enabled() && RaWebsiteLive::isPreview($shop, $host) ? RaWebsiteLive::chosen($shop) : null;
            $html = $t ? RaStorefrontThemes::template($t) : null;
            return $html === null ? null : self::marked(\App\Http\Controllers\RaStorefrontThemesController::withBranding($html, RaThemeShop::css($t, RaThemeShop::branding($shop))), $t['slug']);
        }
        if (strtolower((string) $site->subdomain) !== strtolower($host) && !RaWebsiteLive::isPreview($shop, $host)) return null;
        $t = RaStorefrontThemes::find((string) $site->theme_slug, (string) $site->version);
        $html = $t ? RaStorefrontThemes::template($t) : null;
        if ($html === null) return null;
        $html = self::marked($html, $t['slug']);
        $b = json_decode((string) $site->branding, true);
        return is_array($b) ? \App\Http\Controllers\RaStorefrontThemesController::withBranding($html, RaThemeShop::css($t, $b + ['logo_url' => null, 'primary' => null, 'font' => 'theme'])) : $html;
    }
}
