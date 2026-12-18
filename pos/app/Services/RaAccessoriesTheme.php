<?php

namespace App\Services;

use App\Http\Controllers\StorefrontAccountController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Accessories theme (18 Dec 2026, docs/specs/accessories-theme-20261218.md). Everything is behind
 * RA_ACCESSORIES_THEME_ENABLED (off by default).
 *
 * - Pricing mode per shop and per theme, chosen in POS by the owner or a manager. Only themes whose manifest lists
 *   "trade_only" in pricing_modes offer it (today: the Accessories theme). Default "public" for every shop.
 * - "public": the theme is a normal shop. Prices show and the existing website order (collect and pay in store) is used.
 * - "trade_only": every visitor sees all products, but the catalogue API returns NO price for buy, accessories and parts
 *   items unless the signed-in website account has an approved trade account. Approved accounts get their own trade price
 *   ex VAT (with quantity breaks) and order on account through the existing trade order endpoint. Retail website orders
 *   are refused at the server while the theme serving the address is trade-only.
 * - Website promo codes reuse the till promo codes (ra_promo_codes) that the shop marks "Use on website".
 *   The discount is worked out again on the server when the order is placed.
 */
final class RaAccessoriesTheme
{
    public const SLUG = 'accessories';
    public const MODES = ['public', 'trade_only'];
    public const MODE_NAMES = ['public' => 'Public prices (anyone can buy)', 'trade_only' => 'Trade prices (sign up to view prices and order)'];

    public static function flagOn(): bool
    {
        return (bool) config('ra_accessories_theme.enabled');
    }

    public static function enabled(): bool
    {
        return self::flagOn() && Schema::hasTable('ra_theme_pricing_modes') && Schema::hasTable('ra_accessories_theme_settings');
    }

    public static function promosReady(): bool
    {
        return self::enabled() && Schema::hasTable('ra_promo_codes') && Schema::hasColumn('ra_promo_codes', 'website');
    }

    // ---------- Pricing mode ----------

    /** slug => theme for every listed design with the built-in trade-only setup. */
    public static function pricedThemes(): array
    {
        if (!self::enabled()) return [];
        $out = [];
        foreach (RaStorefrontThemes::gallery() as $t) {
            if (in_array('trade_only', $t['pricing_modes'] ?? [], true)) $out[$t['slug']] = $t;
        }
        return $out;
    }

    public static function mode(int $shop, string $slug): string
    {
        if (!self::enabled()) return 'public';
        $mode = DB::table('ra_theme_pricing_modes')->where('ra_shop_id', $shop)->where('theme_slug', $slug)->value('mode');
        return in_array($mode, self::MODES, true) ? $mode : 'public';
    }

    /** slug => mode for every theme that has the setting. */
    public static function modes(int $shop): array
    {
        $out = [];
        foreach (array_keys(self::pricedThemes()) as $slug) $out[$slug] = self::mode($shop, $slug);
        return $out;
    }

    public static function setMode(int $shop, string $slug, string $mode, int $actor): void
    {
        if (!in_array($mode, self::MODES, true)) throw ValidationException::withMessages(['mode' => 'Choose public prices or trade prices.']);
        if (!isset(self::pricedThemes()[$slug])) throw ValidationException::withMessages(['theme' => 'This design does not have a trade prices setup.']);
        if ($mode === 'trade_only' && !RaTradeWebsite::accountsEnabled()) {
            throw ValidationException::withMessages(['mode' => 'Website trade accounts are not switched on yet, so nobody could see prices. Keep public prices for now.']);
        }
        $before = self::mode($shop, $slug);
        DB::table('ra_theme_pricing_modes')->updateOrInsert(['ra_shop_id' => $shop, 'theme_slug' => $slug],
            ['mode' => $mode, 'updated_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
        self::audit($shop, $actor, 'accessories_theme.pricing_mode', ['theme' => $slug, 'before' => $before, 'after' => $mode]);
    }

    /**
     * The design serving this address: the shop's installed Theme Store site on this subdomain, else the design it
     * published on its main website, else null (standard storefront). Same order as RaDedicatedStorefrontController::home().
     */
    public static function activeSlug(int $shop, ?string $host): ?string
    {
        try {
            if ($host && RaThemeStore::enabled()) {
                $slug = DB::table('ra_theme_sites')->where('ra_shop_id', $shop)->where('subdomain', strtolower($host))
                    ->where('status', 'installed')->value('theme_slug');
                if ($slug) return (string) $slug;
            }
            if (RaStorefrontThemes::publishEnabled()) {
                $c = RaStorefrontThemes::choice($shop);
                if ($c && $c->published_theme) return (string) $c->published_theme;
            }
        } catch (Throwable $e) {
            report($e);
        }
        return null;
    }

    /** Pricing mode for a website request to this address. Public unless the serving design is set to trade only. */
    public static function effectiveMode(int $shop, ?string $host): string
    {
        if (!self::enabled()) return 'public';
        $slug = self::activeSlug($shop, $host);
        if ($slug === null || !isset(self::pricedThemes()[$slug])) return 'public';
        return self::mode($shop, $slug);
    }

    /** The signed-in website account's trade price list, only when it has an approved trade account at this shop. */
    public static function tradeViewer(Request $request, int $shop): ?array
    {
        if (!RaTradeWebsite::accountsEnabled() || !$request->hasSession()) return null;
        $id = $request->session()->get(StorefrontAccountController::ACCOUNT);
        if (!$id) return null;
        $account = DB::table('ra_storefront_accounts')->where('ra_shop_id', $shop)->where('id', $id)->first();
        if (!$account) return null;
        $buyer = RaTradeWebsite::buyer($shop, (int) $account->id);
        if (!$buyer || $buyer->status !== 'approved' || (int) $buyer->ra_shop_id !== $shop) return null;
        try {
            return app(RaTradeWebsite::class)->prices($shop, $buyer);
        } catch (HttpExceptionInterface) {
            return null; // for example no active price list: treated as not approved
        }
    }

    /**
     * Apply the pricing mode to catalogue items before they leave the server. Returns [items, pricing meta or null].
     * Flag off: items unchanged and no meta, so the response is exactly as before.
     */
    public static function gate(Request $request, int $shop, array $items): array
    {
        if (!self::enabled()) return [$items, null];
        if (self::effectiveMode($shop, $request->getHost()) !== 'trade_only') return [self::withWasPrices($shop, $items), ['mode' => 'public']];
        $trade = self::tradeViewer($request, $shop);
        $prices = $trade ? array_column($trade['items'], null, 'id') : [];
        $gated = (array) config('ra_accessories_theme.gated_channels', ['buy', 'accessories', 'parts']);
        foreach ($items as &$item) {
            if (!in_array($item['channel'] ?? null, $gated, true)) continue;
            unset($item['price']);
            $t = $prices[$item['id'] ?? ''] ?? null;
            if ($t) {
                $item['trade'] = ['unitExVat' => $t['unitExVat'], 'breaks' => $t['breaks'], 'vatBps' => $t['vatBps']];
            } else {
                $item['priceLocked'] = true;
            }
        }
        unset($item);
        $meta = ['mode' => 'trade_only', 'trade' => $trade !== null];
        if ($trade) $meta += ['pricesExVat' => true, 'minOrderExVat' => $trade['minOrderExVat'], 'payOnAccount' => $trade['payOnAccount']];
        return [$items, $meta];
    }

    /**
     * Public mode: the shop's own in-store price as the "was" price when its website price is lower, so the theme can show
     * a was-price and a "Save X%" badge from real POS prices. Nothing is invented: no lower website price, no was-price.
     */
    private static function withWasPrices(int $shop, array $items): array
    {
        $ids = [];
        foreach ($items as $i) {
            if (($i['channel'] ?? null) === 'accessories' && preg_match('/^stock-(\d+)$/', (string) ($i['id'] ?? ''), $m)) $ids[] = (int) $m[1];
        }
        if (!$ids) return $items;
        $rows = DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $ids)->whereNotNull('website_price_pence')
            ->whereColumn('price_pence', '>', 'website_price_pence')->pluck('price_pence', 'id');
        foreach ($items as &$i) {
            if (($i['channel'] ?? null) !== 'accessories' || !isset($i['price'])) continue;
            $was = $rows[(int) substr((string) $i['id'], 6)] ?? null;
            if ($was !== null && $was / 100 > $i['price']) $i['wasPrice'] = $was / 100;
        }
        unset($i);
        return $items;
    }

    /** Retail website orders are closed while the design serving this address shows trade prices only. */
    public static function assertRetailOrdersOpen(int $shop, ?string $host): void
    {
        if (self::effectiveMode($shop, $host) === 'trade_only') {
            throw ValidationException::withMessages(['request' => 'Prices on this website are for trade accounts. Sign in with an approved trade account to order.']);
        }
    }

    // ---------- Theme settings ----------

    public static function settings(int $shop): object
    {
        $row = self::enabled() ? DB::table('ra_accessories_theme_settings')->where('ra_shop_id', $shop)->first() : null;
        return (object) ['top_message' => $row->top_message ?? null, 'free_delivery_from_pence' => $row->free_delivery_from_pence ?? null,
            'promo_banner' => $row->promo_banner ?? null, 'promo_banner_code' => $row->promo_banner_code ?? null];
    }

    public static function saveSettings(int $shop, array $d, int $actor): void
    {
        $code = RaTillDiscounts::normaliseCode($d['promo_banner_code'] ?? '');
        if ($code !== '' && !self::websiteCodes($shop)->contains(fn ($p) => $p->code === $code && $p->active)) {
            throw ValidationException::withMessages(['promo_banner_code' => 'Name an active promo code that is switched on for the website.']);
        }
        $free = ($d['free_delivery_from'] ?? null) === null || $d['free_delivery_from'] === '' ? null : (int) round(((float) $d['free_delivery_from']) * 100);
        DB::table('ra_accessories_theme_settings')->updateOrInsert(['ra_shop_id' => $shop], [
            'top_message' => trim((string) ($d['top_message'] ?? '')) ?: null, 'free_delivery_from_pence' => $free,
            'promo_banner' => trim((string) ($d['promo_banner'] ?? '')) ?: null, 'promo_banner_code' => $code ?: null,
            'updated_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
        self::audit($shop, $actor, 'accessories_theme.settings', ['promo_banner_code' => $code ?: null]);
    }

    /** What the website may show. Added to the storefront profile only while the flag is on. */
    public static function publicSettings(int $shop, ?string $host): array
    {
        $s = self::settings($shop);
        $banner = $s->promo_banner;
        $bannerCode = $s->promo_banner_code;
        // A banner code is only shown while that code is still usable on the website.
        if ($bannerCode && !self::usable(self::websiteCodes($shop)->firstWhere('code', $bannerCode))) $bannerCode = null;
        return ['pricingMode' => self::effectiveMode($shop, $host), 'modes' => (object) self::modes($shop),
            'topMessage' => $s->top_message, 'freeDeliveryFrom' => $s->free_delivery_from_pence !== null ? $s->free_delivery_from_pence / 100 : null,
            'promoBanner' => $banner, 'promoCode' => $bannerCode, 'promoCodes' => self::promosReady() && self::websiteCodes($shop)->contains(fn ($p) => self::usable($p)),
            'tradeAccounts' => RaTradeWebsite::accountsEnabled()];
    }

    // ---------- Website promo codes (existing till promo codes, marked for the website) ----------

    public static function websiteCodes(int $shop)
    {
        return self::promosReady() ? DB::table('ra_promo_codes')->where('ra_shop_id', $shop)->where('website', true)->orderBy('code')->get() : collect();
    }

    public static function allCodes(int $shop)
    {
        return Schema::hasTable('ra_promo_codes') ? DB::table('ra_promo_codes')->where('ra_shop_id', $shop)->orderBy('code')->get() : collect();
    }

    public static function setWebsite(int $shop, int $promoId, bool $on, int $actor): void
    {
        abort_unless(self::promosReady(), 404);
        $row = DB::table('ra_promo_codes')->where('ra_shop_id', $shop)->where('id', $promoId)->first();
        abort_unless($row, 404);
        DB::table('ra_promo_codes')->where('id', $row->id)->update(['website' => $on, 'updated_at' => now()]);
        self::audit($shop, $actor, 'accessories_theme.promo_'.($on ? 'website_on' : 'website_off'), ['promo_id' => $row->id, 'code' => $row->code]);
    }

    private static function usable(?object $p, ?string $today = null): bool
    {
        $today ??= now('Europe/London')->toDateString();
        return $p && $p->active && (!$p->starts_on || $today >= $p->starts_on) && (!$p->ends_on || $today <= $p->ends_on)
            && ($p->max_uses === null || $p->uses < $p->max_uses);
    }

    /**
     * Work out a website promo code for basket lines. Same rules as the till (RaTillDiscounts::apply): the minimum spend
     * is checked on the basket before the discount; a percentage or an amount comes off each unit of every matching
     * product (or only products in the code's category). Lines: [['product_id' => int, 'qty' => int, 'unit_pence' => int]].
     * Returns ['promo' => row, 'before' => pence, 'discount' => pence, 'units' => [product_id => discounted unit pence]].
     */
    public static function promoQuote(int $shop, string $code, array $lines, bool $lock = false): array
    {
        if (!self::promosReady()) throw ValidationException::withMessages(['promo_code' => 'Promo codes are not available on this website.']);
        $code = RaTillDiscounts::normaliseCode($code);
        $q = DB::table('ra_promo_codes')->where('ra_shop_id', $shop)->where('code', $code)->where('website', true);
        $promo = $lock ? $q->lockForUpdate()->first() : $q->first();
        $today = now('Europe/London')->toDateString();
        $before = 0;
        foreach ($lines as $l) $before += (int) $l['unit_pence'] * (int) $l['qty'];
        $why = match (true) {
            !$promo || !$promo->active => 'That promo code is not valid.',
            $promo->starts_on && $today < $promo->starts_on => 'That promo code has not started yet.',
            $promo->ends_on && $today > $promo->ends_on => 'That promo code has ended.',
            $promo->max_uses !== null && $promo->uses >= $promo->max_uses => 'That promo code has been used up.',
            $before < (int) $promo->min_spend_pence => 'That promo code needs a spend of £'.number_format($promo->min_spend_pence / 100, 2).'.',
            default => null,
        };
        if ($why) throw ValidationException::withMessages(['promo_code' => $why]);
        $categories = DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', array_column($lines, 'product_id'))->pluck('category', 'id');
        $units = [];
        $discount = 0;
        foreach ($lines as $l) {
            $unit = (int) $l['unit_pence'];
            $cat = (string) ($categories[(int) $l['product_id']] ?? '');
            $off = 0;
            if (!$promo->category || mb_strtolower(trim($cat)) === mb_strtolower($promo->category)) {
                $off = $promo->kind === 'percent' ? intdiv($unit * (int) $promo->value + 50, 100) : min((int) $promo->value, $unit);
            }
            $units[(int) $l['product_id']] = $unit - $off;
            $discount += $off * (int) $l['qty'];
        }
        if ($discount <= 0) throw ValidationException::withMessages(['promo_code' => 'That promo code does not apply to anything in this basket.']);
        return ['promo' => $promo, 'before' => $before, 'discount' => $discount, 'units' => $units];
    }

    /**
     * Inside the website order transaction: lower the stored unit prices, count one use and record the code on the order.
     * The postage line is never discounted. Returns the new order total in pence.
     */
    public static function applyPromoToOrder(int $shop, string $code, array &$details, ?int $postageId, int $total): int
    {
        if (DB::transactionLevel() < 1) throw new \LogicException('Website promo codes must be applied inside the order transaction.');
        $lines = array_values(array_filter($details['items'], fn ($l) => !$postageId || (int) $l['product_id'] !== $postageId));
        $q = self::promoQuote($shop, $code, $lines, true);
        foreach ($details['items'] as &$line) {
            if (isset($q['units'][(int) $line['product_id']]) && (!$postageId || (int) $line['product_id'] !== $postageId)) {
                $line['list_unit_pence'] = (int) $line['unit_pence'];
                $line['unit_pence'] = $q['units'][(int) $line['product_id']];
            }
        }
        unset($line);
        $details['promo'] = ['code' => $q['promo']->code, 'promo_id' => (int) $q['promo']->id, 'before_pence' => $q['before'], 'discount_pence' => $q['discount']];
        DB::table('ra_promo_codes')->where('id', $q['promo']->id)->increment('uses', 1, ['updated_at' => now()]);
        self::audit($shop, null, 'accessories_theme.promo_used', ['promo_id' => (int) $q['promo']->id, 'discount_pence' => $q['discount']]);
        return $total - $q['discount'];
    }

    private static function audit(int $shop, ?int $actor, string $action, array $details): void
    {
        if (Schema::hasTable('ra_audit_logs')) {
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => $action,
                'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
