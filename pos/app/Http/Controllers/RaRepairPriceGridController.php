<?php

namespace App\Http\Controllers;

use App\Support\RaRepairServiceIdentity as Identity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Repairs > Manage repair prices as a spreadsheet-style grid (owner's list, 18 Dec 2026, item 3).
 * Device models run down the left, repair names across the top, prices sit in the cells. Each cell can be set to
 * "Ask for quote", which shows the repair on the website as an "Ask for quote" card instead of a price.
 * Switch: RA_REPAIR_PRICE_GRID_ENABLED (off: every route here is 404).
 */
class RaRepairPriceGridController extends Controller
{
    private const MAX_MODELS = 200;

    private function shop(Request $r, bool $edit = false): int
    {
        abort_unless(config('ra_pos_tools.repair_price_grid') && Schema::hasColumn('ra_repair_services', 'ask_quote'), 404);
        $u = $r->user();
        $roles = $edit ? ['owner', 'manager'] : ['owner', 'manager', 'cashier', 'technician'];
        abort_unless($u && $u->ra_status === 'active' && $u->ra_shop_id && in_array($u->ra_role, $roles, true), 403);
        $shop = (int) $u->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        return $shop;
    }

    public function index(Request $r)
    {
        // Owner, 19 Dec call: Manage Repair Prices is the price grid now. This older page stays reachable only for its
        // "Ask for quote" setting (?classic=1, linked from the grid).
        if (config('ra_pos_tools.repair_price_grid') && !$r->boolean('classic') && RaDevicePriceGridController::allowed($r->user())) return redirect()->route('ra.grid.repairs');
        $shop = $this->shop($r);
        $brand = is_string($r->query('brand')) ? mb_substr(trim($r->query('brand')), 0, 80) : '';
        $q = is_string($r->query('q')) ? mb_substr(trim($r->query('q')), 0, 80) : '';
        $brands = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('active', 1)->distinct()->pluck('brand');
        $brands = \App\Support\RaBrandOrder::sort($brands);
        $modelsQ = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('active', 1)
            ->when($brand !== '', fn ($w) => $w->where('brand', $brand))
            ->when($q !== '', fn ($w) => $w->where('model', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%'))
            ->orderByRaw(\App\Support\RaBrandOrder::sql('brand'))->orderBy('brand')->orderBy('model');
        $total = (clone $modelsQ)->count();
        $models = $modelsQ->limit(self::MAX_MODELS)->get(['id', 'brand', 'model']);

        $services = DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', 1)
            ->whereNotIn('id', DB::table('ra_counter_repair_junk')->where('ra_shop_id', $shop)->select('repair_service_id'))
            ->get(['id', 'device_id', 'repair_name', 'price_pence', 'ask_quote']);
        $repairs = [];
        $cells = [];
        foreach ($services as $s) {
            $key = Identity::key($s->repair_name);
            $repairs[$key] ??= $s->repair_name;
            if ($s->device_id) $cells[$s->device_id][$key] = ['price' => $s->price_pence === null ? '' : number_format($s->price_pence / 100, 2, '.', ''), 'ask' => (bool) $s->ask_quote];
        }
        asort($repairs, SORT_NATURAL | SORT_FLAG_CASE);
        return view('ra.catalog.repair_grid', ['models' => $models, 'repairs' => $repairs, 'cells' => $cells, 'brands' => $brands, 'brand' => $brand, 'q' => $q,
            'total' => $total, 'max' => self::MAX_MODELS, 'canEdit' => in_array($r->user()->ra_role, ['owner', 'manager'], true)]);
    }

    /** Save one cell or many ("Save all"). A cleared cell is left as it was: nothing is deleted from here. */
    public function save(Request $r)
    {
        $shop = $this->shop($r, true);
        $d = $r->validate([
            'cells' => 'required|array|min:1|max:500',
            'cells.*.device_id' => 'required|integer|min:1',
            'cells.*.repair' => 'required|string|max:160',
            'cells.*.price' => 'nullable|numeric|min:0|max:100000',
            'cells.*.ask_quote' => 'sometimes|boolean',
        ]);
        $saved = 0;
        DB::transaction(function () use ($shop, $d, &$saved) {
            foreach ($d['cells'] as $i => $c) {
                $name = trim(preg_replace('/\s+/u', ' ', $c['repair']));
                $ask = (bool) ($c['ask_quote'] ?? false);
                $price = $c['price'] ?? null;
                if ($name === '') throw ValidationException::withMessages(["cells.$i.repair" => 'Enter a repair name.']);
                if (($price === null || $price === '') && !$ask) continue;
                $device = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('id', (int) $c['device_id'])->first();
                if (!$device) throw ValidationException::withMessages(["cells.$i.device_id" => 'That model is not in your catalogue.']);
                $pence = ($price === null || $price === '') ? 0 : (int) round((float) $price * 100);
                Identity::save($shop, $device, $name, ['price_pence' => $pence, 'ask_quote' => $ask, 'is_active' => 1]);
                // Keep the catalogue's own repair type list in step, as adding a repair type does.
                $type = DB::table('ra_catalog_repair_types')->where('ra_shop_id', $shop)->where('device_id', $device->id)->where('name', $name);
                if ((clone $type)->exists()) $type->update(['price_pence' => $pence, 'updated_at' => now()]);
                else DB::table('ra_catalog_repair_types')->insert(['ra_shop_id' => $shop, 'device_id' => $device->id, 'name' => $name, 'price_pence' => $pence,
                    'created_at' => now(), 'updated_at' => now()]);
                $saved++;
            }
        });
        $msg = $saved === 1 ? '1 price saved.' : $saved.' prices saved.';
        return $r->wantsJson() ? response()->json(['saved' => $saved, 'message' => $msg]) : back()->with('message', $msg);
    }
}
