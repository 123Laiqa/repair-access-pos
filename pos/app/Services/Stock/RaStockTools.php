<?php

namespace App\Services\Stock;

use App\Models\User;
use App\Services\RaRefurb;
use App\Services\RaStockCount;
use App\Services\Tickets\RaTicketTools;
use App\Support\RaShopFeatures;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Stock tools (switch stock-tools): value cards, chosen columns, checked adjustments, places and refurbishment batches. */
final class RaStockTools
{
    public const REASONS = ['correction' => 'Stock correction', 'purchase' => 'Goods received', 'opening_stock' => 'Opening stock', 'damage' => 'Damage or write-off', 'return' => 'Return to stock'];
    public const MAX_LINES = 100;
    /** Products list: column => [name, shown at first, owners and managers only]. */
    public const COLUMNS = ['stock' => ['Stock', true, false], 'price' => ['Price and VAT', true, false], 'availability' => ['Availability', true, false], 'barcode' => ['Barcode', false, false], 'trade' => ['Trade price', false, false],
        'cost' => ['Cost price', false, true], 'margin' => ['Profit each, after VAT', false, true], 'value' => ['Stock value at cost', false, true], 'added' => ['Date added', false, false]];

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_product_changes') && RaShopFeatures::allows($shop, 'stock-tools');
    }

    // ---- Value cards and columns --------------------------------------------------------------------

    /** @param list<int> $branches */
    public static function value(int $shop, array $branches): object
    {
        $v = DB::table('ra_stocks as s')->join('ra_products as p', 'p.id', '=', 's.ra_product_id')->where('s.ra_shop_id', $shop)->where('p.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $branches)
            ->where('p.sku', 'not like', 'RA-TILL-%')->where('s.quantity', '>', 0)
            ->selectRaw('COALESCE(SUM(s.quantity),0) as units, COALESCE(SUM(s.quantity * p.cost_pence),0) as cost, COALESCE(SUM(s.quantity * p.price_pence),0) as retail, COUNT(DISTINCT p.id) as products')->first();
        $all = DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', 1)->where('sku', 'not like', 'RA-TILL-%')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_stocks as s')->whereColumn('s.ra_product_id', 'ra_products.id')->whereIn('s.ra_branch_id', $branches)->where('s.quantity', '>', 0))->count();
        $low = DB::table('ra_stock_thresholds as t')->join('ra_products as p', 'p.id', '=', 't.ra_product_id')->leftJoin('ra_stocks as s', fn ($j) => $j->on('s.ra_product_id', '=', 't.ra_product_id')->on('s.ra_branch_id', '=', 't.ra_branch_id'))
            ->where('t.ra_shop_id', $shop)->whereIn('t.ra_branch_id', $branches)->where('t.minimum_quantity', '>', 0)->where('p.is_active', 1)->whereRaw('COALESCE(s.quantity,0) <= t.minimum_quantity')->count();
        return (object) ['units' => (int) $v->units, 'cost' => (int) $v->cost, 'retail' => (int) $v->retail, 'products' => (int) $v->products, 'none' => $all, 'low' => $low];
    }

    /** @return list<string> */
    public static function columns(User $u): array
    {
        $saved = json_decode((string) DB::table('ra_screen_columns')->where('user_id', $u->id)->where('screen', 'products')->value('columns'), true);
        $may = array_filter(self::COLUMNS, fn ($c) => !$c[2] || in_array($u->ra_role, ['owner', 'manager'], true));
        return is_array($saved) ? array_values(array_intersect(array_keys($may), $saved)) : array_keys(array_filter($may, fn ($c) => $c[1]));
    }

    public static function saveColumns(User $u, array $columns): void
    {
        DB::table('ra_screen_columns')->updateOrInsert(['user_id' => $u->id, 'screen' => 'products'], ['columns' => json_encode(array_values(array_intersect(array_keys(self::COLUMNS), $columns))), 'created_at' => now(), 'updated_at' => now()]);
    }

    // ---- Adjustments --------------------------------------------------------------------------------

    /**
     * What each line would do, without saving anything.
     * @param list<array{product: int, change: int, serial: ?string, price: ?int, box: ?string, row: ?string}> $lines
     */
    public static function review(int $shop, int $branch, array $lines): Collection
    {
        $products = DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', array_column($lines, 'product'))->get()->keyBy('id');
        $stock = DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->whereIn('ra_product_id', $products->keys())->pluck('quantity', 'ra_product_id');
        $seen = $out = [];
        foreach ($lines as $l) {
            $p = $products[$l['product']] ?? throw ValidationException::withMessages(['lines' => 'One of these products is no longer in your shop.']);
            $serial = $p->serialized ? trim((string) $l['serial']) : '';
            if ($p->serialized && ($serial === '' || abs($l['change']) !== 1)) throw ValidationException::withMessages(['lines' => $p->name.' is tracked by IMEI. Enter one IMEI on each line, with +1 or -1.']);
            $key = $p->id.'|'.mb_strtolower($serial);
            if (isset($seen[$key])) throw ValidationException::withMessages(['lines' => $p->name.($serial ? ' ('.$serial.')' : '').' is on the list twice. Keep one line for it.']);
            $now = $seen[$p->id.'|now'] ?? (int) ($stock[$p->id] ?? 0);
            $seen[$key] = true; $seen[$p->id.'|now'] = $now + $l['change'];
            $out[] = (object) ['id' => (int) $p->id, 'name' => $p->name, 'sku' => $p->sku, 'serial' => $serial ?: null, 'change' => $l['change'], 'now' => $now, 'after' => $now + $l['change'], 'value' => $l['change'] * (int) $p->cost_pence,
                'price' => $l['change'] > 0 && $l['price'] !== null && $l['price'] !== (int) $p->price_pence ? $l['price'] : null, 'was_price' => (int) $p->price_pence, 'box' => $l['box'] ?? null, 'row' => $l['row'] ?? null];
        }
        return collect($out);
    }

    /** Saves the reviewed list in one go: every line, or none when stock has changed since the review. */
    public static function adjust(User $u, int $branch, string $reason, ?string $note, array $lines, array $expected): int
    {
        return DB::transaction(function () use ($u, $branch, $reason, $note, $lines, $expected) {
            $shop = (int) $u->ra_shop_id;
            $rows = self::review($shop, $branch, $lines);
            foreach ($rows as $i => $r) {
                if ((int) ($expected[$i] ?? PHP_INT_MIN) !== $r->now) throw ValidationException::withMessages(['lines' => 'The stock of '.$r->name.' has changed since you checked it. Nothing was saved. Please check the list again.']);
                try {
                    RaStockCount::adjust($shop, $branch, (int) $u->id, ['product_id' => $r->id, 'change' => $r->change, 'serial' => $r->serial, 'reason' => $reason, 'expected_quantity' => $r->now] + ($r->box !== null || $r->row !== null ? ['box_number' => $r->box, 'row_number' => $r->row] : []));
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(['lines' => $r->name.': '.collect($e->errors())->flatten()->first().' Nothing was saved.']);
                }
                if ($r->price !== null) DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $r->id)->update(['price_pence' => $r->price, 'updated_at' => now()]);
            }
            return DB::table('ra_stock_adjustments')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'user_id' => $u->id, 'reason' => $reason, 'note' => $note, 'created_at' => now(),
                'lines' => json_encode($rows->map(fn ($r) => ['product' => $r->id, 'name' => $r->name, 'serial' => $r->serial, 'from' => $r->now, 'to' => $r->after, 'value' => $r->value])->all())]);
        });
    }

    // ---- Places -------------------------------------------------------------------------------------

    /** Every place at a branch: set up here or already typed on a product. */
    public static function places(int $shop, int $branch): Collection
    {
        $out = [];
        $at = function ($box, $row) use (&$out) { $k = mb_strtolower($box.'|'.$row); return $out[$k] ??= (object) ['id' => null, 'box' => (string) $box, 'row' => (string) $row, 'note' => null, 'products' => 0, 'units' => 0, 'names' => []]; };
        foreach (DB::table('ra_stock_places')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->get() as $p) { $x = $at($p->box_number, $p->row_number); $x->id = $p->id; $x->note = $p->note; }
        foreach (['ra_stocks' => fn ($q) => $q->where('p.serialized', 0), 'ra_serial_units' => fn ($q) => $q->where('s.status', 'in_stock')] as $table => $only) {
            $q = DB::table($table.' as s')->join('ra_products as p', 'p.id', '=', 's.ra_product_id')->where('s.ra_shop_id', $shop)->where('s.ra_branch_id', $branch)
                ->where(fn ($w) => $w->where('s.box_number', '<>', '')->orWhere('s.row_number', '<>', ''))->tap($only)->orderBy('p.name');
            foreach ($q->get(['s.box_number', 's.row_number', 'p.name', DB::raw($table === 'ra_stocks' ? 's.quantity as n' : '1 as n')]) as $r) {
                $x = $at($r->box_number ?? '', $r->row_number ?? '');
                if (!isset($x->names[$r->name])) $x->products++;
                $x->names[$r->name] = ($x->names[$r->name] ?? 0) + (int) $r->n; $x->units += (int) $r->n;
            }
        }
        return collect($out)->sortBy(fn ($x) => $x->box."\t".$x->row, SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** Renames a place. Everything kept there moves with it. */
    public static function movePlace(User $u, int $branch, array $from, array $to): int
    {
        return DB::transaction(function () use ($u, $branch, $from, $to) {
            $n = 0;
            $same = fn ($q, $c, $v) => $v === '' ? $q->where(fn ($w) => $w->whereNull($c)->orWhere($c, '')) : $q->where($c, $v);
            foreach (['ra_stocks', 'ra_serial_units'] as $table) {
                $q = DB::table($table)->where('ra_shop_id', $u->ra_shop_id)->where('ra_branch_id', $branch);
                $same($q, 'box_number', $from[0]); $same($q, 'row_number', $from[1]);
                $n += $q->update(['box_number' => $to[0] ?: null, 'row_number' => $to[1] ?: null, 'updated_at' => now()]);
            }
            $places = fn ($p) => DB::table('ra_stock_places')->where('ra_shop_id', $u->ra_shop_id)->where('ra_branch_id', $branch)->where('box_number', $p[0])->where('row_number', $p[1]);
            $old = $places($from)->first();
            $places($from)->delete();
            if (!$places($to)->exists()) DB::table('ra_stock_places')->insert(['ra_shop_id' => $u->ra_shop_id, 'ra_branch_id' => $branch, 'box_number' => $to[0], 'row_number' => $to[1], 'note' => $old->note ?? null, 'created_at' => now(), 'updated_at' => now()]);
            RaTicketTools::audit($u, 'stock.place_moved', ['branch_id' => $branch, 'from' => $from, 'to' => $to, 'rows' => $n]);
            return $n;
        });
    }

    // ---- Refurbishment batches ----------------------------------------------------------------------

    public const STAGES = ['testing' => 'Testing', 'wiped' => 'Wiped', 'grading' => 'Awaiting quality check', 'done' => 'Back in stock', 'scrapped' => 'Written off'];

    /** Starts each device on the list. Returns why the others could not be started: IMEI => reason. */
    public static function addToBatch(User $u, object $batch, string $list): array
    {
        $serials = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', $list)))));
        if (!$serials) throw ValidationException::withMessages(['serials' => 'Scan or type at least one IMEI or serial.']);
        if (count($serials) > 200) throw ValidationException::withMessages(['serials' => 'Add up to 200 devices at a time.']);
        $failed = [];
        foreach ($serials as $s) {
            try {
                DB::transaction(function () use ($u, $batch, $s) {
                    $job = RaRefurb::start((int) $u->ra_shop_id, $s, (int) $u->id, [(int) $batch->ra_branch_id]);
                    DB::table('ra_refurb_batch_jobs')->insert(['ra_refurb_job_id' => $job, 'ra_refurb_batch_id' => $batch->id]);
                });
            } catch (ValidationException $e) {
                $failed[$s] = collect($e->errors())->flatten()->first();
            }
        }
        return $failed;
    }
}
