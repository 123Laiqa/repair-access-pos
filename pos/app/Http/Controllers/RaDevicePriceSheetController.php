<?php

namespace App\Http\Controllers;

use App\Services\DevicePrices\RaDevicePriceSheet as Sheet;
use App\Services\DevicePricing\RaReferencePrices;
use App\Services\RepairPrices\RaRepairPriceSheet as Models;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Buy and sell prices, owner's design 24 Dec 2026. Sell = the customer sells to the shop; Buy = the customer buys from the shop. */
class RaDevicePriceSheetController extends Controller
{
    private function shop(Request $r, bool $owner = false): int
    {
        $u = $r->user();
        abort_unless(RaDevicePriceGridController::allowed($u) && Sheet::on((int) $u->ra_shop_id) && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 404);
        abort_if($owner && $u->ra_role !== 'owner', 403, 'Only the owner can change the conditions.');
        return (int) $u->ra_shop_id;
    }

    private static function open(array $x): bool
    {
        return $x['sell'] === null || $x['buy'] === null;
    }

    public function sheet(Request $r)
    {
        $shop = $this->shop($r);
        $all = Models::models($shop);
        $brands = $all->pluck('brand')->unique()->values();
        $q = RaRepairPriceSheetController::text($r, 'q');
        $one = $all->firstWhere('id', (int) $r->query('model'));
        $brand = $one->brand ?? RaRepairPriceSheetController::brand($brands, RaRepairPriceSheetController::text($r, 'brand'));
        $empty = $r->boolean('empty') && !$one;
        $models = $one ? collect([$one]) : ($q !== '' ? RaRepairPriceSheetController::search($all, $q) : $all->where('brand', $brand)->values());
        $rows = null;
        if ($empty) {
            $rows = array_map(fn ($some) => array_values(array_filter($some, self::open(...))), Sheet::rows($shop, $models));
            $models = $models->filter(fn ($m) => !empty($rows[$m->id]))->values();
        }
        $per = max(1, (int) config('ra_device_sheet.models_per_page'));
        $page = max(1, (int) $r->query('page', 1));
        $shown = $models->forPage($page, $per)->values();
        $add = $one ? (int) (RaReferencePrices::storage(RaRepairPriceSheetController::text($r, 'add')) ?? 0) : 0;
        $rows ??= Sheet::rows($shop, $shown, $add > 0 ? [$add] : []);
        return view('ra.device-prices.sheet', ['brands' => $brands, 'main' => (array) config('ra_repair_prices.brands'), 'brand' => $brand, 'q' => $one ? '' : $q, 'empty' => $empty, 'one' => $one, 'rows' => $rows,
            'badSize' => $add < 0, 'models' => new LengthAwarePaginator($shown, $models->count(), $per, $page, ['path' => route('ra.grid.devices'), 'query' => array_filter(['brand' => $brand, 'q' => $q, 'empty' => $empty ? 1 : null])]),
            'market' => collect($rows)->flatten(1)->contains(fn ($x) => $x['market']['sell'] || $x['market']['buy']), 'canFill' => collect($rows)->flatten(1)->contains(fn ($x) => (bool) array_filter($x['market']['fill'] ?? [])), 'conditions' => Sheet::conditions($shop), 'ready' => Sheet::words(),
            'owner' => $r->user()->ra_role === 'owner', 'drive' => RaRepairPriceSheetController::drive($r->user()), 'side' => in_array($r->query('side', $r->query('tab') === 'sell' ? 'buy' : ''), ['buy'], true) ? 'buy' : 'sell',
            'others' => Sheet::others($shop), 'older' => Sheet::olderOffers($shop)]);
    }

    public function price(Request $r)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['device' => 'required|integer|min:1', 'size' => 'required|integer|min:0|max:65535', 'condition' => 'required|string|max:12', 'side' => 'required|in:sell,buy', 'colour' => 'nullable|string|max:80', 'value' => 'nullable|string|max:12']);
        $raw = trim((string) ($d['value'] ?? ''));
        $colour = $d['side'] === 'buy' ? trim((string) ($d['colour'] ?? '')) : '';
        $pence = $raw === '' && $colour !== '' ? null : RaDevicePriceGridController::money(str_replace(',', '', $raw));
        if ($pence === null && !($raw === '' && $colour !== '')) throw ValidationException::withMessages(['value' => 'Enter a price like 120 or 119.99.']);
        if ($pence !== null && $pence > 1000000) throw ValidationException::withMessages(['value' => 'That is above £10,000. Check the price.']);
        $user = (int) $r->user()->id;
        if ($d['side'] === 'sell') Sheet::saveSell($shop, $user, (int) $d['device'], (int) $d['size'], $d['condition'], $pence);
        else Sheet::saveBuy($shop, $user, (int) $d['device'], (int) $d['size'], $d['condition'], $colour, $pence);
        $x = collect(Sheet::rows($shop, Models::models($shop)->where('id', (int) $d['device'])->values(), [], false)[(int) $d['device']] ?? [])->first(fn ($x) => $x['size'] === (int) $d['size'] && $x['key'] === $d['condition']);
        return response()->json(['ok' => true, 'sell' => $x['sell'] ?? null, 'buy' => $x['buy'] ?? null, 'colours' => (object) ($x['colours'] ?? []),
            'note' => isset($x['sell'], $x['buy']) && $x['sell'] >= $x['buy'] ? 'Check this one: you would pay the customer as much as you charge, or more.' : null]);
    }

    /** Fills the empty prices of one side of a brand from the market. go = 0 only counts. A few at a time, so no request runs long. */
    public function fill(Request $r)
    {
        $shop = $this->shop($r);
        $d = $r->validate(['brand' => 'required|string|max:100', 'side' => 'required|in:sell,buy', 'level' => 'required|in:low,medium,high', 'go' => 'required|boolean', 'skip' => 'nullable|integer|min:0|max:100000']);
        $models = Models::models($shop)->filter(fn ($m) => $m->brand === $d['brand'])->values();
        $at = ['low' => 0, 'medium' => 1, 'high' => 2][$d['level']];
        $todo = [];
        foreach (Sheet::rows($shop, $models) as $id => $rows) foreach ($rows as $x)
            if ($x[$d['side']] === null && ($x['market']['fill'][$d['side']] ?? false) && ($p = $x['market'][$d['side']][$at] ?? null)) $todo[] = [$id, $x, $p];
        if (!$d['go']) return response()->json(['empty' => count($todo)]);
        $skip = (int) ($d['skip'] ?? 0);
        $done = 0;
        foreach (array_slice($todo, $skip, 20) as [$id, $x, $pence]) {
            try {
                if ($d['side'] === 'sell') Sheet::saveSell($shop, (int) $r->user()->id, $id, $x['size'], $x['key'], $pence);
                else Sheet::saveBuy($shop, (int) $r->user()->id, $id, $x['size'], $x['key'], '', $pence);
                $done++;
            } catch (ValidationException) {
                $skip++; // left empty, for the shop to look at
            }
        }
        return response()->json(['done' => $done, 'skip' => $skip, 'left' => max(0, count($todo) - $done - $skip)]);
    }

    public function conditions(Request $r)
    {
        $shop = $this->shop($r, true);
        $d = $r->validate(['key' => 'required|string|max:12', 'on' => 'nullable|boolean', 'name' => 'required_without:on|nullable|string|max:80', 'lines' => 'nullable|string|max:6000']);
        if (isset($d['on'])) Sheet::keep($shop, (int) $r->user()->id, $d['key'], (bool) $d['on']);
        else Sheet::edit($shop, (int) $r->user()->id, $d['key'], (string) $d['name'], (string) ($d['lines'] ?? ''));
        return response()->json(['conditions' => Sheet::conditions($shop)]);
    }

    // ---------------------------------------------------------------- Super Admin

    private function superAdmin(Request $r): void
    {
        $u = $r->user();
        abort_unless($u && $u->ra_status === 'active' && $u->ra_role === 'super_admin' && \Illuminate\Support\Facades\Schema::hasTable('ra_condition_words'), 403);
    }

    public function admin(Request $r)
    {
        $this->superAdmin($r);
        $saved = DB::table('ra_condition_words')->get()->keyBy('standard');
        $words = [];
        foreach (config('ra_device_sheet.conditions') as $key => $c) {
            $w = $saved->get($key);
            $words[$key] = ['name' => $c['name'], 'short' => $w ? json_decode($w->short, true) : $c['short'], 'detailed' => $w ? json_decode($w->detailed, true) : $c['detailed'], 'at' => $w->approved_at ?? null];
        }
        $shops = DB::table('ra_shops')->where('status', 'approved')->orderBy('name')->get(['id', 'name'])->map(function ($s) {
            $s->on = Sheet::on((int) $s->id);
            $s->models = DB::table('ra_catalog_devices')->where('ra_shop_id', $s->id)->where('active', 1)->count();
            $s->sell = DB::table('ra_sell_valuations')->where('ra_shop_id', $s->id)->whereNull('junked_at')->count();
            $s->buy = DB::table('ra_products as p')->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->where('p.ra_shop_id', $s->id)->where('d.channel', 'buy')->where('p.is_active', 1)->where('p.price_pence', '>', 0)->count();
            $s->conditions = implode(', ', array_column(array_filter(Sheet::conditions((int) $s->id), fn ($c) => $c['on']), 'name'));
            return $s;
        });
        return view('ra.device-prices.admin', ['words' => $words, 'shops' => $shops, 'approved' => $saved->whereNotNull('approved_at')->count() === count($words),
            'market' => RaReferencePrices::enabled() ? DB::table('ra_reference_prices')->where('review_status', 'accepted')->count() : 0]);
    }

    /** Saves the ready words. The Detailed ones reach shops once they are approved too. Words a shop already uses are never changed. */
    public function words(Request $r)
    {
        $this->superAdmin($r);
        $d = $r->validate(['detailed_ok' => 'nullable|boolean', 'words' => 'required|array', 'words.*.short' => 'required|string|max:1000', 'words.*.detailed' => 'required|string|max:3000']);
        foreach (array_keys(config('ra_device_sheet.conditions')) as $key) {
            abort_unless(isset($d['words'][$key]), 422, 'Write the words for every condition.');
            $lines = array_map(fn ($t) => json_encode(array_slice(array_values(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 500), preg_split('/\R/u', $t)), fn ($l) => $l !== '')), 0, 30)), $d['words'][$key]);
            DB::table('ra_condition_words')->updateOrInsert(['standard' => $key], ['short' => $lines['short'], 'detailed' => $lines['detailed'], 'updated_at' => now()] + (!empty($d['detailed_ok']) ? ['approved_at' => now(), 'approved_by' => $r->user()->id] : []));
        }
        return back()->with('message', !empty($d['detailed_ok']) ? 'Approved. Shops can now pick the Detailed words too.' : 'Saved.');
    }
}
