<?php

namespace App\Services\Prices;

use App\Services\Connections\RaDeviceChecks;
use App\Services\DevicePrices\RaDevicePriceSheet as Devices;
use App\Services\RaStockCount;
use App\Services\RepairPrices\RaRepairPriceSheet as Models;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * The Stock page beside the one price page (owner's design, 26 Dec 2026). Models, grades and prices come from the Prices page and
 * can't be changed here; a shop adds IMEIs for devices and types a number for accessories. Every change goes through the same
 * stock movement as Inventory, with its reason kept behind the scenes.
 */
final class RaPriceStock
{
    private static function no(string $why, string $field = 'value'): never
    {
        throw ValidationException::withMessages([$field => $why]);
    }

    /** @return array<int, int> product => in stock at this branch */
    private static function counts(int $shop, int $branch, array $ids): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique($ids)), 500) as $some)
            foreach (DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->whereIn('ra_product_id', $some)->pluck('quantity', 'ra_product_id') as $id => $n) $out[(int) $id] = (int) $n;
        return $out;
    }

    // ---------------------------------------------------------------- devices

    /** The devices with a Buy price: [['d','n','t' type,'g','gl','key','grade','p','q','st','cols']] in the order of the Prices page. */
    public static function devices(int $shop, int $branch, Collection $models): array
    {
        $columns = RaPricePage::columns($shop, 'buy');
        $rows = Devices::rows($shop, $models, [], false);
        $ids = [];
        foreach ($rows as $some) foreach ($some as $x) if (($x['side'] ?? '') === 'buy') array_push($ids, ...$x['all']);
        $n = self::counts($shop, $branch, $ids);
        $out = [];
        foreach ($models as $m) foreach ($rows[$m->id] ?? [] as $x) {
            if (($x['side'] ?? '') !== 'buy' || !$x['buy'] || !isset($columns[$x['key']])) continue;
            $out[] = ['d' => (int) $m->id, 'n' => $m->model, 't' => $m->type, 'g' => $x['size'], 'gl' => Devices::size($x['size']), 'key' => $x['key'], 'grade' => $columns[$x['key']]['label'], 'p' => $x['buy'], 'q' => (bool) $x['quote'],
                'st' => array_sum(array_map(fn ($id) => $n[$id] ?? 0, $x['all'])), 'cols' => array_map('strval', array_keys($x['colours']))];
        }
        return $out;
    }

    private static function row(int $shop, int $branch, int $device, int $size, string $key): array
    {
        $m = Models::models($shop)->firstWhere('id', $device) ?? self::no('That model is not in your catalogue any more. Refresh the page.');
        foreach (self::devices($shop, $branch, collect([$m])) as $x) if ($x['g'] === $size && $x['key'] === $key) return $x;
        self::no('Put a price on it first, on the Prices page under Buy.');
    }

    /** @return list<array{imei: string, colour: string}> what is in stock at this branch behind one row */
    public static function units(int $shop, int $branch, int $device, int $size, string $key): array
    {
        self::row($shop, $branch, $device, $size, $key);
        return DB::table('ra_serial_units as u')->join('ra_catalog_product_details as d', 'd.product_id', '=', 'u.ra_product_id')->where('u.ra_shop_id', $shop)->where('d.ra_shop_id', $shop)->where('u.ra_branch_id', $branch)
            ->where('u.status', 'in_stock')->whereIn('u.ra_product_id', Devices::cellProducts($shop, $device, $size, $key))->orderBy('u.id')->limit(300)->get(['u.serial', 'd.colour'])
            ->map(fn ($u) => ['imei' => $u->serial, 'colour' => (string) $u->colour])->all();
    }

    /** One IMEI or serial number, checked. Phones need a real IMEI; a laptop or a watch may only have a serial number. */
    public static function imei(string $raw, string $type): string
    {
        $raw = trim($raw);
        if ($imei = RaDeviceChecks::normalise($raw)) return $imei;
        if ($type === 'phone' || preg_match('/^[\d\s-]{15,}$/', $raw)) self::no("$raw is not a valid IMEI. It has 15 digits; dial *#06# on the phone to see it.", 'imei');
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9\/ -]{3,59}$/D', $raw)) self::no('Type the IMEI or the serial number.', 'imei');
        return strtoupper($raw);
    }

    /**
     * Adds devices to one row, all or none.
     * @param list<array{imei: string, colour?: ?string}> $some
     * @return array{st: int, added: int, ask: list<string>} ask = warnings to agree to first; nothing was added
     */
    public static function add(int $shop, int $user, int $branch, int $device, int $size, string $key, array $some, bool $anyway): array
    {
        $row = self::row($shop, $branch, $device, $size, $key);
        $list = [];
        foreach ($some as $x) {
            $imei = self::imei((string) $x['imei'], $row['t']);
            if (isset($list[$imei])) self::no("$imei is on this list twice.", 'imei');
            $colour = trim(preg_replace('/\s+/u', ' ', (string) ($x['colour'] ?? '')) ?? '');
            if (mb_strlen($colour) > 80 || preg_match('/[\p{Cc}\p{Cf}]/u', $colour)) self::no('Enter a colour of up to 80 letters.', 'colour');
            $list[$imei] = $colour;
        }
        if (!$list) self::no('Scan or type an IMEI.', 'imei');
        $taken = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('serial', array_map('strval', array_keys($list)))->get(['serial', 'status'])->first();
        if ($taken) self::no($taken->status === 'in_stock' ? "$taken->serial is already in your stock." : "$taken->serial was in your stock before. Bring it back from Inventory.", 'imei');
        if (!$anyway && ($ask = self::warnings($shop, $user, $branch, array_map('strval', array_keys($list))))) return ['st' => $row['st'], 'added' => 0, 'ask' => $ask];
        DB::transaction(function () use ($shop, $user, $branch, $device, $size, $key, $list) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $to = [];
            foreach ($list as $imei => $colour) {
                $to[Devices::fold($colour)] ??= self::product($shop, $user, $device, $size, $key, $colour);
                RaStockCount::adjust($shop, $branch, $user, ['product_id' => $to[Devices::fold($colour)], 'change' => 1, 'serial' => (string) $imei, 'reason' => 'purchase']);
            }
        }, 3);
        return ['st' => self::row($shop, $branch, $device, $size, $key)['st'], 'added' => count($list), 'ask' => []];
    }

    /** What the shop's own IMEI checks say. A check that costs money is never started from here. */
    private static function warnings(int $shop, int $user, int $branch, array $imeis): array
    {
        if (!RaDeviceChecks::available()) return [];
        $out = [];
        foreach ($imeis as $imei) {
            if (!RaDeviceChecks::normalise($imei)) continue;
            $c = RaDeviceChecks::latest($shop, $imei);
            if (!$c && (int) config('ra_connections.imei_price_pence') === 0) {
                try { $c = RaDeviceChecks::run($shop, $branch, $user, $imei, 'buying'); } catch (\RuntimeException|ValidationException) { $c = null; } // no provider or today's limit: the shop can still add its stock
            }
            if ($c && in_array($c->result, ['blacklisted', 'finance_owed'], true)) $out[] = "$imei: ".RaDeviceChecks::RESULTS[$c->result];
        }
        return $out;
    }

    /** The device in the shop's list for this colour. A new colour shares the price, and shows on the website like the others. */
    private static function product(int $shop, int $user, int $device, int $size, string $key, string $colour): int
    {
        $find = function () use ($shop, $device, $size, $key) {
            return DB::table('ra_products as p')->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->where('p.ra_shop_id', $shop)->whereIn('p.id', Devices::cellProducts($shop, $device, $size, $key))
                ->orderByDesc('p.serialized')->orderBy('p.id')->get(['p.id', 'p.serialized', 'p.price_pence', 'p.publish_website', 'p.ask_quote', 'd.colour', 'd.category_id']);
        };
        $mine = fn (Collection $all) => $all->first(fn ($p) => Devices::fold($p->colour) === Devices::fold($colour));
        $all = $find();
        if (!$p = $mine($all)) {
            $like = $all->first(fn ($p) => trim((string) $p->colour) === '' && $p->price_pence) ?? $all->first(fn ($p) => (bool) $p->price_pence);
            Devices::saveBuy($shop, $user, $device, $size, $key, $colour, (int) $like->price_pence);
            $p = $mine($find()) ?? self::no('That colour could not be added. Try again.');
            DB::table('ra_products')->where('id', $p->id)->update(['publish_website' => $like->publish_website, 'ask_quote' => $like->ask_quote]);
            DB::table('ra_catalog_product_details')->where('ra_shop_id', $shop)->where('product_id', $p->id)->whereNull('category_id')->update(['category_id' => $like->category_id]);
        }
        if (!$p->serialized) {
            // Counted without IMEIs so far. With nothing in stock it can start tracking them; otherwise the count would no longer add up.
            if (DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_product_id', $p->id)->where('quantity', '!=', 0)->exists()) self::no('These are counted without IMEIs today. Set that count to 0 in Inventory first, then add their IMEIs here.', 'imei');
            DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $p->id)->update(['serialized' => 1, 'updated_at' => now()]);
        }
        return (int) $p->id;
    }

    // ---------------------------------------------------------------- accessories

    /** One category as lines: [['a' first column, 'i' item id, 'n' name, 'p', 'q', 'st']], only what is live. */
    public static function accessories(int $shop, int $branch, ?array $cat, ?Collection $models, int $sub, string $q = ''): array
    {
        $items = array_filter(RaPriceAccessories::items($shop), fn ($x) => $x['lp']);
        $lines = [];
        if ($q !== '' || !$cat) {
            $words = preg_split('/\s+/', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY);
            $name = [];
            foreach (RaPriceAccessories::categories($shop) as $c) $name += [$c['id'] => $c['n']] + $c['subs'];
            foreach ($items as $x) { foreach ($words as $w) if (!str_contains(mb_strtolower($x['n']), $w)) continue 2; $lines[] = [$name[$x['c'] ?? 0] ?? '', $x['n'], $x]; }
        } elseif ($cat['goes'] === 'any' || isset($cat['forms'][$cat['id']])) {
            foreach ($cat['subs'] + [$cat['id'] => $cat['subs'] ? 'Other' : $cat['n']] as $id => $n) if (!$sub || $sub === $id) foreach ($items as $x) if ($x['c'] === $id) $lines[] = [$n, $x['n'], $x];
        } else {
            [$columns, $rows] = RaPriceAccessories::table($cat, $items, [], $models, $sub);
            foreach ($rows as $r) foreach ($columns as $c) { $ids = $r['cells'][$c['id']] ?? []; foreach ($ids as $id) $lines[] = [$r['n'], count($ids) > 1 ? $items[$id]['n'] : $c['n'], $items[$id]]; }
        }
        $n = self::counts($shop, $branch, array_map(fn ($l) => $l[2]['id'], $lines));
        return array_map(fn ($l) => ['a' => $l[0], 'i' => $l[2]['id'], 'n' => $l[1], 'p' => $l[2]['lp'], 'q' => $l[2]['q'], 'st' => $n[$l[2]['id']] ?? 0], $lines);
    }

    /** Sets the number of one accessory. $was = the number the person saw, so a sale in between is never overwritten. */
    public static function count(int $shop, int $user, int $branch, int $id, int $to, int $was, bool $received): int
    {
        if (!isset(RaPriceAccessories::items($shop, [$id])[$id])) self::no('That accessory is not on your list any more. Refresh the page.');
        if ($to < 0 || $to > 100000 || abs($to - $was) > 10000) self::no('Type a number of up to 10,000 more or less.');
        if ($to !== $was) try {
            RaStockCount::adjust($shop, $branch, $user, ['product_id' => $id, 'change' => $to - $was, 'expected_quantity' => $was, 'reason' => $received && $to > $was ? 'purchase' : 'correction']);
        } catch (ValidationException $e) {
            $now = self::counts($shop, $branch, [$id])[$id] ?? 0;
            throw $now === $was ? $e : ValidationException::withMessages(['value' => "The stock changed to $now meanwhile. Check the number and try again."]);
        }
        return self::counts($shop, $branch, [$id])[$id] ?? 0;
    }
}
