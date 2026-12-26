<?php

namespace App\Http\Controllers;

use App\Services\RaRetailRateSheet;
use App\Services\RaTradeConditions;
use App\Support\RaRepairServiceIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Owner, 18 Dec 2026: the price grid look for repair prices and for device buy/sell prices.
 *  - Repair grid: models down the left, repairs across the top, a price in each cell. Saved through the same rules
 *    as the repair price sheet (catalogue repair and counter service kept in step).
 *  - Device grid: models down the left, memory size x condition across the top. The stored kinds are named from the
 *    shop's side: buy = what the shop pays a customer (Sell To Us offers), sell = the shop's retail device price (one
 *    IMEI-tracked product per model, size and condition). People read them from the customer's side since 24 Dec 2026:
 *    buy shows as "Sell to us", sell as "Buy from us". Stock and IMEIs are added separately in Inventory.
 */
class RaDevicePriceGridController extends Controller
{
    public const DEFAULT_SIZES = [64, 128, 256, 512];

    public static function allowed($u): bool
    {
        return $u && (bool) config('ra_price_grids.enabled') && $u->ra_status === 'active' && $u->ra_shop_id
            && in_array($u->ra_role, ['owner', 'manager'], true) && Schema::hasTable('ra_catalog_devices');
    }

    private function shop(Request $r): int
    {
        abort_unless(self::allowed($r->user()), 404);
        $shop = (int) $r->user()->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 404);
        return $shop;
    }

    public static function money(string $raw): ?int
    {
        $raw = ltrim(trim($raw), '£');
        if (!preg_match('/^(\d{1,7})(?:\.(\d{1,2}))?$/', $raw, $m)) return null;
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    private static function pounds(?int $pence): string
    {
        return $pence === null ? '' : number_format($pence / 100, 2, '.', '');
    }

    // ---------------------------------------------------------------- repairs

    public function repairs(Request $r)
    {
        $shop = $this->shop($r);
        if (!$r->boolean('grid') && $to = RaPricePageController::moved($r, 'repairs')) return $to;
        if (\App\Services\RepairPrices\RaRepairPriceSheet::on($shop) && !$r->boolean('grid')) return app(RaRepairPriceSheetController::class)->sheet($r);
        $f = RaPriceGridController::deviceFilter($r, $shop);
        $q = mb_substr(trim((string) $r->query('q', '')), 0, 60);
        $models = RaPriceGridController::modelQuery($shop, $f, $q)->where('active', true)->orderByDesc('id')->paginate(40, ['id', 'model', 'brand'])->withQueryString();
        $ids = collect($models->items())->pluck('id')->all();
        $grid = []; $names = [];
        if ($ids) {
            foreach (DB::table('ra_catalog_repair_types')->where('ra_shop_id', $shop)->whereIn('device_id', $ids)->get(['device_id', 'name', 'price_pence']) as $t) {
                $k = RaRepairServiceIdentity::key($t->name);
                $names[$k] ??= trim($t->name);
                $grid[$t->device_id][$k] = (int) $t->price_pence;
            }
            $junk = Schema::hasTable('ra_counter_repair_junk') ? DB::table('ra_counter_repair_junk')->where('ra_shop_id', $shop)->pluck('repair_service_id')->flip()->all() : [];
            foreach (DB::table('ra_repair_services')->where('ra_shop_id', $shop)->whereIn('device_id', $ids)->get(['id', 'device_id', 'repair_name', 'price_pence']) as $s) {
                $k = RaRepairServiceIdentity::key($s->repair_name);
                if (isset($junk[$s->id])) { $grid[$s->device_id][$k] = 'junk'; continue; }
                $names[$k] ??= trim($s->repair_name);
                $grid[$s->device_id][$k] = (int) $s->price_pence; // the counter price is what the till charges
            }
        }
        $count = array_count_values(array_merge(...array_map('array_keys', array_values($grid ?: [[]]))));
        uksort($names, fn ($a, $b) => ($count[$b] ?? 0) <=> ($count[$a] ?? 0) ?: strcmp($a, $b));
        $standard = Schema::hasTable('ra_repair_type_names') ? DB::table('ra_repair_type_names')->orderBy('name')->pluck('name')->all() : [];
        foreach (array_merge($names ? [] : $standard, (array) $r->query('add', [])) as $extra) {
            $extra = mb_substr(trim((string) $extra), 0, 160);
            if ($extra !== '') $names[RaRepairServiceIdentity::key($extra)] ??= $extra;
        }
        return view('ra.grids.repairs', $f + compact('q', 'models', 'grid', 'names'));
    }

    public function repairCell(Request $r, RaRetailRateSheet $sheet)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['device_id' => 'required|integer|min:1', 'repair' => 'required|string|min:2|max:160', 'value' => 'nullable|string|max:12']);
        abort_unless(DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('id', $d['device_id'])->exists(), 404);
        $pence = self::money((string) ($d['value'] ?? ''));
        if ($pence === null) return response()->json(['ok' => false, 'message' => trim((string) ($d['value'] ?? '')) === '' ? 'To remove a repair, use the repair prices list.' : 'Enter a price like 49.99.'], 422);
        try {
            self::saveRepair($sheet, $shop, (int) $r->user()->id, (int) $d['device_id'], $d['repair'], $pence);
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'message' => collect($e->errors())->flatten()->first()], 422);
        }
        return response()->json(['ok' => true, 'display' => self::pounds($pence)]);
    }

    /** One repair price, saved for the till, Book a Repair and the catalogue together. */
    public static function saveRepair(RaRetailRateSheet $sheet, int $shop, int $user, int $device, string $repair, int $pence): void
    {
        $row = ['model_id' => (string) $device, 'service' => trim($repair), 'price' => self::pounds($pence), 'active' => '1'];
        $plan = $sheet->preview('repair', $shop, $row);
        $sheet->write('repair', $shop, $row, $plan['fingerprint']);
        self::audit($shop, $user, 'price_grid.repair', ['device_id' => $device, 'repair' => trim($repair), 'price_pence' => $pence]);
    }

    // ---------------------------------------------------------------- devices

    public function devices(Request $r, RaTradeConditions $conditions)
    {
        $shop = $this->shop($r);
        if ($to = RaPricePageController::moved($r, $r->query('tab') === 'sell' || $r->query('side') === 'buy' ? 'buy' : 'sell')) return $to;
        if (\App\Services\DevicePrices\RaDevicePriceSheet::on($shop) && !$r->boolean('grid')) return app(RaDevicePriceSheetController::class)->sheet($r);
        $tab = in_array($r->query('tab'), ['both', 'buy', 'sell'], true) ? $r->query('tab') : 'both';
        $f = RaPriceGridController::deviceFilter($r, $shop);
        $q = mb_substr(trim((string) $r->query('q', '')), 0, 60);
        $models = RaPriceGridController::modelQuery($shop, $f, $q)->where('active', true)->orderByDesc('id')
            ->paginate(30, ['id', 'model', 'brand', 'device_type_id', 'device_brand_id'])->withQueryString();
        $ids = collect($models->items())->pluck('id')->all();

        // Conditions: the shop's active trade-in conditions; per model only the ones that apply to it.
        $defs = array_values(array_filter($conditions->definitions($shop), fn ($c) => $c['active']));
        $applies = [];
        foreach ($models->items() as $m) {
            $obj = (object) ['id' => $m->id, 'type_id' => $m->device_type_id, 'brand_id' => $m->device_brand_id];
            foreach ($defs as $c) if ($conditions->matches($c, $obj)) $applies[$m->id][$c['id']] = true;
        }
        $conds = array_values(array_filter($defs, fn ($c) => collect($applies)->contains(fn ($a) => isset($a[$c['id']]))));
        if (!$conds) $conds = [['id' => 0, 'name' => 'Any condition']];

        $buy = []; $sell = []; $sizes = [];
        if ($ids) {
            foreach (DB::table('ra_sell_valuations')->where('ra_shop_id', $shop)->whereIn('device_id', $ids)->whereNull('junked_at')->whereNull('condition_review')
                ->whereNull('memory_gb')->where(fn ($w) => $w->whereNull('colour')->orWhere('colour', ''))->get(['device_id', 'storage_gb', 'trade_condition_id', 'offer_pence']) as $v) {
                $buy[$v->device_id][(int) $v->storage_gb][(int) $v->trade_condition_id] = (int) $v->offer_pence;
                if ($v->storage_gb) $sizes[(int) $v->storage_gb] = true;
            }
            foreach ($this->sellRows($shop, $ids) as $p) {
                $sell[$p->device_id][(int) $p->storage_gb][mb_strtolower(trim((string) $p->condition))] = (int) $p->price_pence;
                if ($p->storage_gb) $sizes[(int) $p->storage_gb] = true;
            }
        }
        foreach (array_filter(array_map('intval', explode(',', (string) $r->query('sizes', '')))) as $s) if ($s > 0 && $s <= 65535) $sizes[$s] = true;
        $sizes = array_keys($sizes) ?: self::DEFAULT_SIZES;
        sort($sizes);
        return view('ra.grids.devices', $f + compact('q', 'tab', 'models', 'conds', 'applies', 'buy', 'sell', 'sizes') + ['hasConditions' => (bool) $defs]);
    }

    private function sellRows(int $shop, array $ids)
    {
        return DB::table('ra_products as p')->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')
            ->where('p.ra_shop_id', $shop)->where('d.channel', 'buy')->whereIn('d.device_id', $ids)->where('p.is_active', true)
            ->when(Schema::hasTable('ra_retail_junk'), fn ($w) => $w->whereNotIn('p.id', DB::table('ra_retail_junk')->where('ra_shop_id', $shop)->select('product_id')))
            ->orderBy('p.id')->get(['p.id', 'p.price_pence', 'd.device_id', 'd.storage_gb', 'd.condition']);
    }

    public function deviceCell(Request $r, RaRetailRateSheet $sheet)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['device_id' => 'required|integer|min:1', 'kind' => 'required|in:buy,sell', 'storage_gb' => 'required|integer|min:1|max:65535',
            'condition_id' => 'required|integer|min:0', 'value' => 'nullable|string|max:12']);
        $model = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('id', $d['device_id'])->first(['id', 'model', 'brand']);
        abort_unless($model, 404);
        $pence = self::money((string) ($d['value'] ?? ''));
        if ($pence === null) return response()->json(['ok' => false, 'message' => 'Enter a price like 120 or 119.99.'], 422);
        $cond = null;
        if ((int) $d['condition_id'] > 0) {
            $cond = collect(app(RaTradeConditions::class)->definitions($shop))->firstWhere('id', (int) $d['condition_id']);
            if (!$cond || !$cond['active']) return response()->json(['ok' => false, 'message' => 'That condition is no longer active.'], 422);
        }
        $user = (int) $r->user()->id;
        if ($d['kind'] === 'buy') {
            if (!$cond) return response()->json(['ok' => false, 'message' => 'Add your trade-in conditions first (Sell To Us → Conditions).'], 422);
            $row = ['model_id' => (string) $model->id, 'condition' => $cond['name'], 'storage_gb' => (string) $d['storage_gb'], 'offer' => self::pounds($pence)];
            try {
                $plan = $sheet->preview('trade', $shop, $row);
                $sheet->write('trade', $shop, $row, $plan['fingerprint']);
            } catch (ValidationException $e) {
                return response()->json(['ok' => false, 'message' => collect($e->errors())->flatten()->first()], 422);
            }
        } else {
            $condName = $cond['name'] ?? '';
            $this->saveSell($shop, $model, (int) $d['storage_gb'], $condName, $pence);
        }
        self::audit($shop, $user, 'price_grid.device_'.$d['kind'], ['device_id' => (int) $model->id, 'storage_gb' => (int) $d['storage_gb'], 'condition' => $cond['name'] ?? null, 'price_pence' => $pence]);
        return response()->json(['ok' => true, 'display' => self::pounds($pence)]);
    }

    /** Sets the retail price of every matching device product (all colours), or creates one IMEI-tracked product. */
    private function saveSell(int $shop, object $model, int $storage, string $cond, int $pence): void
    {
        DB::transaction(function () use ($shop, $model, $storage, $cond, $pence) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            $ids = collect($this->sellRows($shop, [$model->id]))->filter(fn ($p) => (int) $p->storage_gb === $storage && mb_strtolower(trim((string) $p->condition)) === mb_strtolower($cond))->pluck('id')->all();
            if ($ids) {
                DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $ids)->update(['price_pence' => $pence, 'updated_at' => now()]);
                return;
            }
            $label = $storage >= 1024 && $storage % 1024 === 0 ? ($storage / 1024).'TB' : $storage.'GB';
            $name = mb_substr(trim($model->model.' '.$label.' '.$cond), 0, 180);
            $base = strtoupper('DEV-'.$model->id.'-'.$storage.($cond !== '' ? '-'.preg_replace('/[^A-Za-z0-9]+/', '', $cond) : ''));
            $base = mb_substr($base, 0, 90); $sku = $base; $n = 2;
            while (DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', $sku)->exists()) $sku = $base.'-'.$n++;
            $vat = (int) (DB::table('ra_products as p')->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->where('p.ra_shop_id', $shop)->where('d.channel', 'buy')
                ->groupBy('p.vat_bps')->orderByRaw('COUNT(*) DESC')->value('p.vat_bps') ?? 0);
            $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'name' => $name, 'sku' => $sku, 'category' => 'Devices', 'barcode' => null, 'price_pence' => $pence,
                'cost_pence' => 0, 'vat_bps' => $vat, 'serialized' => 1, 'is_active' => 1, 'publish_website' => 0, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $id, 'channel' => 'buy', 'category_id' => null, 'device_id' => $model->id,
                'brand' => mb_substr((string) $model->brand, 0, 100), 'condition' => $cond !== '' ? $cond : null, 'storage_gb' => $storage, 'created_at' => now(), 'updated_at' => now()]);
        }, 3);
    }

    private static function audit(int $shop, int $user, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $user, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
