<?php

namespace App\Http\Controllers;

use App\Support\RaActiveBranch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * POS-05 top-bar lookup: IMEI / serial (exact, as text), SKU, barcode or product name, within the signed-in user's
 * shop and permitted branches. IMEIs are masked in results; links go only to screens the user can already open.
 */
class RaLookupController extends Controller
{
    private const ROLES = ['owner', 'manager', 'cashier', 'technician', 'staff'];

    private function user(Request $r)
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, self::ROLES, true), 403);
        return $u;
    }

    /** Presentation separators removed; letters kept (some serials are alphanumeric). */
    public static function normalise(string $q): string
    {
        return strtoupper(preg_replace('/[\s\-\.\/]+/', '', trim($q)));
    }

    public static function mask(string $id): string
    {
        $len = strlen($id);
        return $len <= 4 ? str_repeat('•', $len) : str_repeat('•', $len - 4) . substr($id, -4);
    }

    public function search(Request $r)
    {
        $u = $this->user($r);
        $raw = mb_substr(trim((string) $r->query('q', '')), 0, 120);
        if (mb_strlen($raw) < 2) return response()->json(['results' => [], 'summary' => 'Type at least 2 characters.']);
        $branches = RaActiveBranch::allowed($u);
        $ids = $branches->pluck('id')->all();
        $names = $branches->pluck('name', 'id');
        $shop = (int) $u->ra_shop_id;
        $norm = self::normalise($raw);
        $results = [];
        $canSales = in_array($u->ra_role, ['owner', 'manager', 'cashier'], true);
        $canStock = in_array($u->ra_role, ['owner', 'manager'], true);

        // 1. Identifier match (IMEI / serial): exact text comparison, leading zeros preserved.
        if (preg_match('/^[A-Z0-9]{5,30}$/', $norm)) {
            $cands = array_values(array_unique([$norm, strtoupper(trim($raw)), strtoupper(\App\Services\RaScanStock::serial($shop, $norm))]));
            foreach (DB::table('ra_serial_units as s')->leftJoin('ra_products as p', 'p.id', '=', 's.ra_product_id')
                ->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $ids)->whereIn(DB::raw('upper(s.serial)'), $cands)
                ->get(['s.*', 'p.name as product_name', 'p.sku']) as $s) {
                $sold = $s->ra_sale_id !== null || $s->status === 'sold';
                $results[] = ['type' => 'device', 'title' => $s->product_name ?? 'Device', 'identifier' => self::mask($s->serial), 'branch' => $names[$s->ra_branch_id] ?? null,
                    'status' => $sold ? 'Sold' : ucfirst(str_replace('_', ' ', (string) $s->status ?: 'in stock')), 'reference' => $sold && $s->ra_sale_id ? 'Sale #' . $s->ra_sale_id : ($s->sku ? 'SKU ' . $s->sku : 'Unit #' . $s->id),
                    'location' => self::location($s->box_number, $s->row_number),
                    'url' => $sold && $s->ra_sale_id && $canSales ? route('ra.sales.show', $s->ra_sale_id) : ($canStock ? route('ra.inventory', ['q' => $s->sku]) : null)];
            }
            foreach (DB::table('ra_repairs')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $ids)->whereIn(DB::raw("upper(replace(replace(imei_serial,' ',''),'-',''))"), $cands)
                ->orderByDesc('id')->limit(10)->get() as $rep) {
                $results[] = ['type' => 'repair', 'title' => trim($rep->device_brand . ' ' . $rep->device_model) ?: 'Repair', 'identifier' => self::mask($norm), 'branch' => $names[$rep->ra_branch_id] ?? null,
                    'status' => ucfirst(str_replace('_', ' ', $rep->status)), 'reference' => 'Repair #' . $rep->id, 'location' => null,
                    'url' => route('ra.repairs.show', $rep->slug ?: $rep->id)];
            }
            foreach (DB::table('ra_catalog_buy_intakes')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $ids)->whereIn(DB::raw("upper(replace(replace(imei_serial,' ',''),'-',''))"), $cands)
                ->whereNull('serial_unit_id')->orderByDesc('id')->limit(5)->get() as $in) {
                $results[] = ['type' => 'trade-in', 'title' => 'Trade-in', 'identifier' => self::mask($norm), 'branch' => $names[$in->ra_branch_id] ?? null,
                    'status' => ucfirst($in->status), 'reference' => 'Intake #' . $in->id, 'location' => null, 'url' => $canStock ? route('ra.catalog.index', ['tab' => 'intakes']) : null];
            }
        }

        // 2. Products by exact SKU / barcode, then name or model contains.
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $raw) . '%';
        $products = DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', 1)
            ->where(fn ($q) => $q->where('sku', $raw)->orWhere('barcode', $raw)->orWhere('name', 'like', $like))
            ->orderByRaw('case when sku = ? or barcode = ? then 0 else 1 end', [$raw, $raw])->orderBy('name')->limit(10)->get();
        $stocks = DB::table('ra_stocks')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $ids)->whereIn('ra_product_id', $products->pluck('id'))->get()->groupBy('ra_product_id');
        foreach ($products as $p) {
            $holdings = $stocks[$p->id] ?? collect();
            $results[] = ['type' => $p->serialized ? 'device' : 'product', 'title' => $p->name, 'identifier' => $p->sku ? 'SKU ' . $p->sku : null,
                'branch' => $holdings->count() === 1 ? ($names[$holdings->first()->ra_branch_id] ?? null) : ($holdings->count() > 1 ? $holdings->count() . ' branches' : null),
                'status' => $holdings->sum('quantity') > 0 ? 'In stock (' . $holdings->sum('quantity') . ')' : 'Out of stock', 'reference' => '£' . number_format($p->price_pence / 100, 2),
                'location' => $holdings->map(fn ($h) => ($names[$h->ra_branch_id] ?? '') . ': ' . (self::location($h->box_number, $h->row_number) ?? 'no box/row') . ' · ' . $h->quantity)->implode('; ') ?: null,
                'url' => $canStock ? route('ra.inventory', ['q' => $p->sku ?: $p->name]) : ($canSales ? route('ra.checkout') : null)];
        }
        $closed = \App\Services\Staff\RaStaffRoles::closed($u);
        if ($closed) $results = array_values(array_filter($results, fn ($x) => !in_array($x['type'] === 'repair' ? 'repairs' : 'stock', $closed, true)
            && !($x['url'] && \App\Services\Staff\RaStaffRoles::blocks($u, (string) parse_url($x['url'], PHP_URL_PATH)))));
        $n = count($results);
        return response()->json(['results' => array_slice($results, 0, 25),
            'summary' => $n ? $n . ' result' . ($n === 1 ? '' : 's') . ' in your branches' : 'No match in your branches for “' . $raw . '”.']);
    }

    public function setBranch(Request $r)
    {
        $u = $this->user($r);
        $id = (int) $r->input('branch_id');
        abort_unless(RaActiveBranch::set($u, $id), 403);
        return back()->with('message', 'Working at ' . DB::table('ra_branches')->where('id', $id)->value('name') . '.');
    }

    /** Box / Row for a branch stock holding or a serialised device. Owners and managers only. */
    public function saveLocation(Request $r)
    {
        $u = $this->user($r);
        abort_unless(in_array($u->ra_role, ['owner', 'manager'], true), 403);
        $d = $r->validate(['kind' => 'required|in:stock,unit', 'id' => 'required|integer', 'box_number' => 'nullable|string|max:40', 'row_number' => 'nullable|string|max:40']);
        $table = $d['kind'] === 'stock' ? 'ra_stocks' : 'ra_serial_units';
        $row = DB::table($table)->where('id', $d['id'])->where('ra_shop_id', $u->ra_shop_id)->whereIn('ra_branch_id', RaActiveBranch::allowed($u)->pluck('id'))->first();
        abort_unless($row, 404);
        $clean = fn ($v) => ($v = trim((string) $v)) === '' ? null : $v; // text: leading zeros kept, blanks independent
        DB::table($table)->where('id', $row->id)->update(['box_number' => $clean($d['box_number'] ?? null), 'row_number' => $clean($d['row_number'] ?? null), 'updated_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'action' => 'stock.location_changed',
            'details' => json_encode(['table' => $table, 'id' => $row->id, 'box' => $clean($d['box_number'] ?? null), 'row' => $clean($d['row_number'] ?? null)]), 'created_at' => now(), 'updated_at' => now()]);
        return $r->expectsJson() ? response()->json(['ok' => true]) : back()->with('message', 'Location saved.');
    }

    private static function location(?string $box, ?string $row): ?string
    {
        $parts = array_filter([$box !== null && $box !== '' ? 'Box ' . $box : null, $row !== null && $row !== '' ? 'Row ' . $row : null]);
        return $parts ? implode(' · ', $parts) : null;
    }
}
