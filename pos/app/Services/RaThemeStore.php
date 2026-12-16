<?php

namespace App\Services;

use App\Services\ThemeStore\{SimulatedThemeGateway, ThemeCheckoutGateway};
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

    public static function gateway(): ThemeCheckoutGateway
    {
        if (self::$gateway) return self::$gateway;
        // Only staging test payments exist. Live charging needs a provider account and separate approval.
        abort_unless(config('ra_storefront_themes.gateway') === 'simulated', 503, 'Theme payments are not available.');
        return new SimulatedThemeGateway;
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

    public static function price(string $slug): int
    {
        return (int) DB::table('ra_theme_prices')->where('slug', $slug)->value('price_pence');
    }

    public static function prices(): array
    {
        return DB::table('ra_theme_prices')->pluck('price_pence', 'slug')->map(fn ($p) => (int) $p)->all();
    }

    public static function setPrice(string $slug, int $pence, int $actor): void
    {
        if (!array_filter(RaStorefrontThemes::all(), fn ($t) => $t['slug'] === $slug)) self::fail('Unknown theme.', 'slug');
        if ($pence < 0 || $pence > 1000000) self::fail('Enter a price from £0 to £10,000.', 'price');
        $before = self::price($slug);
        DB::table('ra_theme_prices')->updateOrInsert(['slug' => $slug], ['price_pence' => $pence, 'updated_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
        self::audit(null, $actor, 'themes.price_set', ['slug' => $slug, 'before' => $before, 'after' => $pence]);
    }

    public static function licence(int $shop): ?object
    {
        return DB::table('ra_website_licences')->where('ra_shop_id', $shop)->first();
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

    /** The shop's current design (sold to it), if any. */
    public static function owned(int $shop): ?object
    {
        return DB::table('ra_theme_claims')->where('ra_shop_id', $shop)->where('status', 'sold')->orderByDesc('id')->first();
    }

    /** Every amount the shop would pay for this design, shown before it confirms. */
    public static function quote(int $shop, array $t): array
    {
        $licence = self::licence($shop);
        $owned = self::owned($shop);
        $price = self::price($t['slug']);
        $lines = [];
        if ($owned && $owned->theme_slug === $t['slug']) {
            return ['lines' => [], 'total' => 0, 'kind' => 'same', 'premium' => $price > 0, 'licence' => (bool) $licence];
        }
        if (!$licence) $lines[] = ['label' => 'Website licence (one-off, includes one standard design)', 'pence' => (int) config('ra_storefront_themes.licence_pence', 85000), 'key' => 'licence'];
        if ($price > 0) $lines[] = ['label' => ($owned ? 'Design change: ' : 'Premium design: ').$t['name'], 'pence' => $price, 'key' => 'theme'];
        elseif ($owned) $lines[] = ['label' => 'Design change: '.$t['name'].' (free design)', 'pence' => 0, 'key' => 'theme'];
        else $lines[] = ['label' => 'Standard design: '.$t['name'].($licence ? '' : ' (included)'), 'pence' => 0, 'key' => 'theme'];
        return ['lines' => $lines, 'total' => array_sum(array_column($lines, 'pence')), 'kind' => $owned ? 'switch' : 'first', 'premium' => $price > 0,
            'licence' => (bool) $licence];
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
        if ($t['status'] !== 'ready' || !RaStorefrontThemes::template($t)) self::fail('That theme is not available yet.');
        self::expireHolds();
        $open = DB::table('ra_theme_orders')->where('ra_shop_id', $shop)->where('theme_slug', $t['slug'])->where('status', 'pending')->first();
        if ($open) return ['order' => $open, 'url' => $open->provider_ref ? route('ra.website.themes.test-pay', $open->provider_ref) : null];
        $quote = self::quote($shop, $t);
        if ($quote['kind'] === 'same') {
            self::install($shop, $actor, $t);
            return ['order' => null, 'url' => null];
        }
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
            return ['order' => DB::table('ra_theme_orders')->where('id', $order->id)->first(), 'url' => null];
        }
        $g = self::gateway();
        $start = $g->start($order);
        DB::table('ra_theme_orders')->where('id', $order->id)->update(['provider' => $g->name(), 'provider_ref' => $start['ref'], 'updated_at' => now()]);
        return ['order' => DB::table('ra_theme_orders')->where('id', $order->id)->first(), 'url' => $start['url']];
    }

    /**
     * A payment provider event. Each event id is handled once; a repeat returns 'duplicate' and changes nothing.
     * $type: paid | failed
     */
    public static function paymentEvent(string $eventId, string $ref, string $type): string
    {
        $order = DB::table('ra_theme_orders')->where('provider_ref', $ref)->first();
        $inserted = DB::table('ra_theme_payment_events')->insertOrIgnore(['provider_event_id' => mb_substr($eventId, 0, 120), 'ra_theme_order_id' => $order?->id,
            'type' => $type, 'outcome' => 'received', 'created_at' => now(), 'updated_at' => now()]);
        if (!$inserted) return 'duplicate';
        if (!$order) $outcome = 'unknown_order';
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
            // The shop's previous design (if it is switching) goes back to the gallery.
            $previous = DB::table('ra_theme_claims')->where('ra_shop_id', $o->ra_shop_id)->where('status', 'sold')->where('theme_slug', '!=', $o->theme_slug)->get();
            DB::table('ra_theme_claims')->whereIn('id', $previous->pluck('id'))->delete();
            if ($claim) {
                DB::table('ra_theme_claims')->where('id', $claim->id)->update(['status' => 'sold', 'hold_expires_at' => null, 'version' => $o->version, 'updated_at' => now()]);
            } else {
                DB::table('ra_theme_claims')->insert(['theme_slug' => $o->theme_slug, 'ra_shop_id' => $o->ra_shop_id, 'version' => $o->version,
                    'claimed_by' => $o->created_by, 'status' => 'sold', 'ra_theme_order_id' => $o->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('ra_theme_orders')->where('id', $o->id)->update(['status' => 'paid', 'paid_at' => now(), 'updated_at' => now()]);
            self::audit((int) $o->ra_shop_id, $actor, 'themes.purchased', ['order' => $o->id, 'theme' => $o->theme_slug, 'total_pence' => (int) $o->total_pence,
                'released' => $previous->pluck('theme_slug')->all()]);
            return 'fulfilled';
        });
        if ($result === 'fulfilled') {
            $o = DB::table('ra_theme_orders')->where('id', $orderId)->first();
            $t = RaStorefrontThemes::find($o->theme_slug, $o->version);
            if ($t) self::install((int) $o->ra_shop_id, (int) $o->created_by, $t);
        }
        return $result;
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

    /** Template for a request to the shop's theme subdomain; null elsewhere (the main domain keeps its published design). */
    public static function templateForHost(int $shop, string $host): ?string
    {
        if (!self::enabled()) return null;
        $site = DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->where('subdomain', strtolower($host))->where('status', 'installed')->first();
        if (!$site) return null;
        $t = RaStorefrontThemes::find((string) $site->theme_slug, (string) $site->version);
        $html = $t ? RaStorefrontThemes::template($t) : null;
        if ($html === null) return null;
        $b = json_decode((string) $site->branding, true);
        return is_array($b) ? \App\Http\Controllers\RaStorefrontThemesController::withBranding($html, RaThemeShop::css($t, $b + ['logo_url' => null, 'primary' => null, 'font' => 'theme'])) : $html;
    }
}
