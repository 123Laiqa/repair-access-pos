<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Trade POS bulk lists, shared by Bulk Stock Add and Bulk Sales.
 *
 * One row per line, separated by a comma, tab or spaces:
 *   SKU, quantity     for items counted by quantity (parts, accessories)
 *   SKU, IMEI         for a tracked device: one row per device
 *   IMEI              (bulk sales only) a device already in the branch's stock
 * check*() never writes anything; every row gets a status and a plain message.
 */
final class RaBulkLines
{
    public const MAX_ROWS = 300;
    public const MAX_QTY = 10000;

    /** @return array<int, array{line:int, a:string, b:string}> */
    public static function parse(string $text): array
    {
        $rows = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) ?: [] as $i => $raw) {
            $raw = trim($raw);
            if ($raw === '' || str_starts_with($raw, '#')) continue;
            // With a comma, tab or semicolon those separate the values (so a SKU may contain spaces); otherwise spaces do.
            $cells = preg_split(preg_match('/[,\t;]/', $raw) ? '/\s*[,\t;]\s*/u' : '/\s+/u', $raw) ?: [];
            $cells = array_values(array_filter(array_map('trim', $cells), fn ($c) => $c !== ''));
            $rows[] = ['line' => $i + 1, 'a' => mb_substr($cells[0] ?? '', 0, 121), 'b' => mb_substr($cells[1] ?? '', 0, 121), 'extra' => count($cells) > 2];
        }
        return $rows;
    }

    private static function products(int $shop, array $skus)
    {
        return DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('sku', array_values(array_unique($skus)))->get()->keyBy(fn ($p) => mb_strtoupper($p->sku));
    }

    private static function lineBlocked(int $shop, $products): array
    {
        $enabled = RaTradeLines::enabled($shop);
        $out = [];
        foreach (RaTradeLines::linesFor($shop, $products) as $id => $line) {
            if ($line !== null && !$enabled[$line]) $out[$id] = RaTradeLines::NAMES[$line];
        }
        return $out;
    }

    private static function summary(array $rows): array
    {
        $ok = count(array_filter($rows, fn ($r) => $r['status'] === 'ok'));
        return ['rows' => $rows, 'ready' => $ok, 'problems' => count($rows) - $ok];
    }

    /** Bulk Stock Add: what would be added to one branch. */
    public static function checkStock(int $shop, int $branch, string $text): array
    {
        $parsed = self::parse($text);
        if (count($parsed) > self::MAX_ROWS) return ['error' => 'Add up to '.self::MAX_ROWS.' rows at a time.'];
        $products = self::products($shop, array_map(fn ($r) => $r['a'], $parsed));
        $blocked = self::lineBlocked($shop, $products->values());
        $serials = array_values(array_filter(array_map(fn ($r) => $r['b'], $parsed)));
        $existing = $serials ? DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('serial', $serials)->pluck('status', 'serial') : collect();
        $current = DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)
            ->whereIn('ra_product_id', $products->pluck('id'))->pluck('quantity', 'ra_product_id');
        $seenSerial = []; $seenSku = []; $rows = [];
        foreach ($parsed as $r) {
            $p = $products->get(mb_strtoupper($r['a']));
            $row = ['line' => $r['line'], 'sku' => $r['a'], 'product_id' => $p ? (int) $p->id : null, 'name' => $p->name ?? null,
                'serial' => '', 'quantity' => 0, 'current' => $p ? (int) ($current[$p->id] ?? 0) : null, 'status' => 'ok', 'message' => 'Ready to add.'];
            $fail = function (string $status, string $msg) use (&$row) { $row['status'] = $status; $row['message'] = $msg; };
            if (!$p) $fail('not_found', 'No product with this SKU in your shop.');
            elseif ($r['extra']) $fail('invalid', 'Use two values: SKU and quantity, or SKU and IMEI.');
            elseif (isset($blocked[$p->id])) $fail('switched_off', $blocked[$p->id].' sales are switched off in Plugins.');
            elseif ($p->serialized) {
                $row['serial'] = $r['b']; $row['quantity'] = 1;
                $k = mb_strtoupper($r['b']);
                if ($r['b'] === '' || preg_match('/^\d{1,4}$/', $r['b'])) $fail('needs_imei', 'Tracked device: one row per device with its IMEI or serial, not a quantity.');
                elseif (mb_strlen($r['b']) > 120) $fail('invalid', 'IMEI or serial is longer than 120 characters.');
                elseif (isset($seenSerial[$k])) $fail('duplicate', 'IMEI listed more than once.');
                elseif ($existing->has($r['b'])) $fail('exists', 'This IMEI is already recorded in your shop ('.str_replace('_', ' ', (string) $existing[$r['b']]).').');
                $seenSerial[$k] = true;
            } else {
                if (!preg_match('/^\d{1,5}$/', $r['b']) || (int) $r['b'] < 1 || (int) $r['b'] > self::MAX_QTY) $fail('invalid', 'Enter a whole quantity from 1 to '.self::MAX_QTY.'.');
                elseif (isset($seenSku[$p->id])) $fail('duplicate', 'SKU listed more than once. Put the total on one row.');
                else $row['quantity'] = (int) $r['b'];
                $seenSku[$p->id] = true;
            }
            $rows[] = $row;
        }
        return self::summary($rows);
    }

    /** Bulk Sales: what can be sold from one branch now, priced from the list that applies. */
    public static function checkSale(int $shop, int $branch, string $text, ?object $priceList, array $inCartSerials = []): array
    {
        $parsed = self::parse($text);
        if (count($parsed) > self::MAX_ROWS) return ['error' => 'Check up to '.self::MAX_ROWS.' rows at a time.'];
        // A single value that is not a SKU is looked up as an IMEI/serial in this branch.
        $products = self::products($shop, array_map(fn ($r) => $r['a'], $parsed));
        $lone = array_values(array_filter(array_map(fn ($r) => ($r['b'] === '' && !$products->has(mb_strtoupper($r['a']))) ? $r['a'] : null, $parsed)));
        $serialsWanted = array_merge($lone, array_values(array_filter(array_map(fn ($r) => $r['b'], $parsed))));
        $units = $serialsWanted ? DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('serial', $serialsWanted)->get()->groupBy('serial') : collect();
        $unitProducts = $units->flatten(1)->pluck('ra_product_id')->unique();
        $all = $products->values()->merge(DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $unitProducts)->get())->unique('id')->keyBy('id');
        $blocked = self::lineBlocked($shop, $all->values());
        $prices = RaPriceLists::prices($shop, $priceList, $all->values());
        $own = $units->isNotEmpty() && Phones\GridPhones::on($shop) ? Phones\PhoneTill::prices($shop, $units->keys()->all()) : [];
        $ids = $all->keys()->all();
        $physical = DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->whereIn('ra_product_id', $ids)->pluck('quantity', 'ra_product_id');
        $held = DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->whereIn('ra_product_id', $ids)
            ->where('status', 'reserved')->groupBy('ra_product_id')->selectRaw('ra_product_id, SUM(quantity) AS held')->pluck('held', 'ra_product_id');
        $reservedSerials = DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)
            ->where('status', 'reserved')->whereNotNull('serial')->pluck('serial')->flip();
        $holds = \App\Support\RaStockRequestHolds::byProductBranch($shop, [$branch], $ids);
        $left = [];
        foreach ($ids as $id) $left[$id] = max(0, (int) ($physical[$id] ?? 0) - (int) ($held[$id] ?? 0) - (int) ($holds[$id.':'.$branch] ?? 0));
        $inCart = array_flip(array_map('mb_strtoupper', array_filter(array_map('trim', $inCartSerials))));
        $seenSerial = []; $seenSku = []; $rows = [];
        foreach ($parsed as $r) {
            $p = $products->get(mb_strtoupper($r['a']));
            $serial = $p ? ($p->serialized ? $r['b'] : '') : ($r['b'] === '' ? $r['a'] : '');
            if (!$p && $serial !== '') {
                $u = ($units->get($serial) ?? collect())->firstWhere('ra_branch_id', $branch) ?? ($units->get($serial) ?? collect())->first();
                $p = $u ? $all->get($u->ra_product_id) : null;
            }
            $row = ['line' => $r['line'], 'input' => trim($r['a'].' '.$r['b']), 'product_id' => $p ? (int) $p->id : null, 'name' => $p->name ?? null, 'sku' => $p->sku ?? null,
                'serial' => $serial, 'quantity' => 0, 'unit_pence' => $p ? (int) $prices[$p->id] : 0, 'line_pence' => 0, 'serialized' => (bool) ($p->serialized ?? false),
                'status' => 'ok', 'message' => 'Ready to add.'];
            // The price beside the IMEI comes first. The product's own price goes with it, for the till's list.
            $mine = $own[mb_strtoupper($serial)] ?? null;
            if ($p && $mine && $mine['i'] === (int) $p->id) { $row['product_pence'] = $row['unit_pence']; $row['unit_pence'] = $mine['p']; }
            $fail = function (string $status, string $msg) use (&$row) { $row['status'] = $status; $row['message'] = $msg; };
            if (!$p) $fail('not_found', $serial !== '' && $r['b'] === '' ? 'No product with this SKU, and no device with this IMEI in your shop.' : 'No product with this SKU in your shop.');
            elseif ($r['extra']) $fail('invalid', 'Use SKU and quantity, SKU and IMEI, or just the IMEI.');
            elseif (!$p->is_active) $fail('inactive', 'This product is not active.');
            elseif (isset($blocked[$p->id])) $fail('switched_off', $blocked[$p->id].' sales are switched off in Plugins.');
            elseif ($p->serialized) {
                $k = mb_strtoupper($serial);
                $unit = ($units->get($serial) ?? collect())->first(fn ($u) => (int) $u->ra_product_id === (int) $p->id);
                if ($serial === '' || preg_match('/^\d{1,4}$/', $serial)) $fail('needs_imei', 'Tracked device: one row per device with its IMEI, not a quantity.');
                elseif (isset($seenSerial[$k])) $fail('duplicate', 'IMEI listed more than once.');
                elseif (isset($inCart[$k])) $fail('in_cart', 'Already in this cart.');
                elseif (!$unit) $fail('not_found', 'This IMEI is not recorded for this product.');
                elseif ((int) $unit->ra_branch_id !== $branch) $fail('other_branch', 'This device is at another branch.');
                elseif ($unit->status !== 'in_stock') $fail('unavailable', 'This device is not in stock ('.str_replace('_', ' ', $unit->status).').');
                elseif ($reservedSerials->has($serial)) $fail('reserved', 'This device is held for an online order.');
                elseif (($left[$p->id] ?? 0) < 1) $fail('unavailable', 'No sellable stock left for this product at this branch.');
                else { $row['quantity'] = 1; $left[$p->id]--; }
                $seenSerial[$k] = true;
            } else {
                if (!preg_match('/^\d{1,3}$/', $r['b']) || (int) $r['b'] < 1 || (int) $r['b'] > 100) $fail('invalid', 'Enter a whole quantity from 1 to 100.');
                elseif (isset($seenSku[$p->id])) $fail('duplicate', 'SKU listed more than once. Put the total on one row.');
                elseif ((int) $r['b'] > ($left[$p->id] ?? 0)) $fail('short', 'Only '.($left[$p->id] ?? 0).' available at this branch.');
                else { $row['quantity'] = (int) $r['b']; $left[$p->id] -= (int) $r['b']; }
                $seenSku[$p->id] = true;
            }
            if ($row['status'] === 'ok') $row['line_pence'] = $row['unit_pence'] * $row['quantity'];
            $rows[] = $row;
        }
        $out = self::summary($rows);
        $out['total_pence'] = array_sum(array_column(array_filter($rows, fn ($r) => $r['status'] === 'ok'), 'line_pence'));
        return $out;
    }
}
