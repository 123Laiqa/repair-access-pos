<?php

namespace App\Services;

use App\Support\StorefrontTenant;
use Illuminate\Support\Facades\DB;

/**
 * Read-only price lookup for live chat ("how much is an iPhone 17 Pro Max screen?").
 *
 * Repair prices come from exactly what the storefront shows (StorefrontCatalogue::items for the shop and branch),
 * so hidden models, unpublished services and junked services never appear. A device that only has a published
 * quotation offer answers "ask_for_quote". Trade part prices are only returned to a signed-in website account
 * with an approved trade account at the same shop; anyone else gets "unavailable" with no figure.
 * Nothing here changes prices, bookings, stock, payments or orders.
 *
 * Result statuses: price, ask_for_quote, ambiguous, missing, unavailable.
 */
final class RaLiveChatQuotes
{
    public static function enabled(): bool { return RaLiveChat::enabled() && (bool) config('ra_live_chat.quote_api_enabled'); }

    public static function norm(string $s): string
    {
        $s = mb_strtolower($s);
        $s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s) ?? '';
        return trim(preg_replace('/\s+/', ' ', $s) ?? '');
    }

    private static function tokens(string $s): array { return array_values(array_filter(explode(' ', self::norm($s)), 'strlen')); }

    /** Pick from $names: exact match first, then names containing every word of the query. */
    private static function match(string $query, array $names): array
    {
        $q = self::norm($query);
        if ($q === '') return [];
        $exact = array_keys(array_filter($names, fn ($n) => self::norm($n) === $q));
        if ($exact) return $exact;
        $want = self::tokens($query);
        return array_keys(array_filter($names, function ($n) use ($want) {
            $have = self::tokens($n);
            foreach ($want as $w) if (!in_array($w, $have, true)) return false;
            return true;
        }));
    }

    /**
     * $shop and $branch must be the verified storefront tenant (or a worker job's thread). $accountId is the
     * signed-in website account, re-checked here for trade entitlement.
     */
    public function lookup(int $shop, int $branch, string $channel, array $q, ?int $accountId): array
    {
        $channel = in_array($channel, RaLiveChat::CHANNELS, true) ? $channel : 'retail';
        $device = trim(mb_substr((string) ($q['device'] ?? ''), 0, 120));
        $repair = trim(mb_substr((string) ($q['repair'] ?? ''), 0, 120));
        $part = trim(mb_substr((string) ($q['part'] ?? ''), 0, 120));

        if ($part !== '') return $this->part($shop, $channel, $part, $accountId);
        if ($device === '') return ['status' => 'missing', 'message' => 'Which device is it?'];

        // Keep whatever website tenant this request already had, and put it back afterwards.
        $prior = StorefrontTenant::bound() ? [StorefrontTenant::shop(), StorefrontTenant::branch(), StorefrontTenant::domain()] : null;
        try {
            StorefrontTenant::use($shop, $branch);
            StorefrontCatalogue::$channel = 'web';
            $items = array_values(array_filter(StorefrontCatalogue::items(false, $branch), fn ($i) => ($i['channel'] ?? '') === 'repair'));
        } catch (\Throwable) {
            return ['status' => 'unavailable', 'message' => 'Prices cannot be checked right now. A member of the team can help.'];
        } finally {
            StorefrontTenant::reset();
            if ($prior) StorefrontTenant::use(...$prior);
        }

        $labels = [];
        foreach ($items as $k => $i) $labels[$k] = ShopRepairQuotations::modelLabel((string) $i['brand'], (string) $i['name']);
        $hits = self::match($device, $labels);
        if (!$hits) {
            // Try the model name on its own (customers often leave out the brand).
            $hits = self::match($device, array_map(fn ($i) => (string) $i['name'], $items));
        }
        if (count($hits) > 1) {
            return ['status' => 'ambiguous', 'question' => 'device', 'message' => 'Which model do you mean?',
                'options' => array_slice(array_values(array_map(fn ($k) => $labels[$k], $hits)), 0, 8)];
        }
        if (!$hits) return $this->quoteOnly($shop, $device, $repair) ?? ['status' => 'missing', 'message' => "We couldn't find that device in our online price list."];

        $item = $items[$hits[0]];
        $label = $labels[$hits[0]];
        $services = [];
        foreach ($item['services'] as [$name]) {
            $byBranch = (array) ($item['branchRepairPrices']->{$name} ?? []);
            $pence = $byBranch[$branch] ?? $byBranch[(string) $branch] ?? null;
            if ($pence !== null && (int) $pence > 0) $services[$name] = (int) $pence;
        }
        if ($repair === '') {
            return ['status' => 'ambiguous', 'question' => 'repair', 'device' => $label, 'message' => 'Which repair do you need?',
                'options' => array_slice(array_keys($services), 0, 12)];
        }
        $names = array_keys($services);
        $r = self::match($repair, $names);
        if (count($r) > 1) {
            return ['status' => 'ambiguous', 'question' => 'repair', 'device' => $label, 'message' => 'Which repair do you mean?',
                'options' => array_slice(array_values(array_map(fn ($k) => $names[$k], $r)), 0, 12)];
        }
        if (!$r) {
            return $this->quoteOnly($shop, $label, $repair, (int) substr((string) $item['id'], 7))
                ?? ['status' => 'missing', 'device' => $label, 'message' => "That repair isn't in our online price list for this device.", 'options' => array_slice($names, 0, 12)];
        }
        $name = $names[$r[0]];
        return ['status' => 'price', 'device' => $label, 'repair' => $name, 'price' => ['amount' => $services[$name] / 100, 'currency' => 'GBP', 'basis' => 'retail_inc_vat'],
            'branch' => (string) DB::table('ra_branches')->where('id', $branch)->value('name'), 'message' => 'Price shown on our website for this branch. Final price is confirmed when the device is checked.'];
    }

    /** Every repair the shop's website shows a price for at this branch, in pence. The same source as lookup(). */
    public static function items(int $shop, int $branch): array
    {
        $prior = StorefrontTenant::bound() ? [StorefrontTenant::shop(), StorefrontTenant::branch(), StorefrontTenant::domain()] : null;
        try {
            StorefrontTenant::use($shop, $branch);
            StorefrontCatalogue::$channel = 'web';
            $items = array_filter(StorefrontCatalogue::items(false, $branch), fn ($i) => ($i['channel'] ?? '') === 'repair');
        } catch (\Throwable) {
            return [];
        } finally {
            StorefrontTenant::reset();
            if ($prior) StorefrontTenant::use(...$prior);
        }
        $out = [];
        foreach ($items as $i) {
            $prices = [];
            foreach ($i['services'] as [$name]) {
                $by = (array) ($i['branchRepairPrices']->{$name} ?? []);
                $p = (int) ($by[$branch] ?? $by[(string) $branch] ?? 0);
                if ($p > 0) $prices[$name] = $p;
            }
            $out[] = ['deviceId' => (int) substr((string) $i['id'], 7), 'brand' => (string) $i['brand'], 'name' => (string) $i['name'],
                'label' => ShopRepairQuotations::modelLabel((string) $i['brand'], (string) $i['name']), 'prices' => $prices];
        }
        return $out;
    }

    /** A published "ask for a quote" service for this device (hidden models are never matched). */
    private function quoteOnly(int $shop, string $device, string $repair, ?int $deviceId = null): ?array
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable(ShopRepairQuotations::OFFERS)) return null;
        $rows = ShopRepairQuotations::publicOffers($shop)->get(['q.device_id', 'q.service', 'd.model', 'b.name as brand']);
        if ($deviceId !== null) {
            $rows = $rows->where('device_id', $deviceId);
        } else {
            $labels = $rows->mapWithKeys(fn ($o) => [$o->device_id => ShopRepairQuotations::modelLabel((string) $o->brand, (string) $o->model)])->all();
            $ids = array_keys(array_filter($labels, fn ($l) => self::match($device, [$l]) !== []));
            if (count($ids) !== 1) return null;
            $rows = $rows->where('device_id', $ids[0]);
        }
        if ($rows->isEmpty()) return null;
        $services = $rows->pluck('service')->all();
        if ($repair !== '' && !self::match($repair, $services)) return null;
        $first = $rows->first();
        return ['status' => 'ask_for_quote', 'device' => ShopRepairQuotations::modelLabel((string) $first->brand, (string) $first->model),
            'message' => 'This repair is priced on request. Ask for a quote and the team will reply with a price.'];
    }

    private function part(int $shop, string $channel, string $part, ?int $accountId): array
    {
        if ($channel !== 'trade' || !RaTradeWebsite::accountsEnabled()) {
            return ['status' => 'unavailable', 'reason' => 'trade_only', 'message' => 'Part prices are shown to approved trade accounts.'];
        }
        $buyer = $accountId ? RaTradeWebsite::buyer($shop, $accountId) : null;
        if (!$buyer || $buyer->status !== 'approved' || (int) $buyer->ra_shop_id !== $shop) {
            return ['status' => 'unavailable', 'reason' => 'trade_sign_in_required', 'message' => 'Sign in with an approved trade account to see trade prices.'];
        }
        try {
            $items = app(RaTradeWebsite::class)->prices($shop, $buyer)['items'];
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException) {
            return ['status' => 'unavailable', 'reason' => 'trade_account_inactive', 'message' => 'Your trade prices are not set up yet. A member of the team can help.'];
        }
        $names = array_map(fn ($i) => (string) $i['name'], $items);
        $hits = self::match($part, $names);
        if (count($hits) > 1) return ['status' => 'ambiguous', 'question' => 'part', 'message' => 'Which part do you mean?', 'options' => array_slice(array_map(fn ($k) => $names[$k], $hits), 0, 8)];
        if (!$hits) return ['status' => 'missing', 'message' => "We couldn't find that part in your trade price list."];
        $i = $items[$hits[0]];
        return ['status' => 'price', 'part' => $i['name'], 'price' => ['amount' => $i['unitExVat'], 'currency' => 'GBP', 'basis' => 'trade_ex_vat'], 'breaks' => $i['breaks']];
    }
}
