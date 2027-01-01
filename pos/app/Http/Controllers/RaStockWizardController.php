<?php

namespace App\Http\Controllers;

use App\Models\RaBranch;
use App\Services\RaStockCount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Add stock in four short steps (owner's list, 18 Dec 2026, item 4):
 * 1 find the product, 2 say how many (or scan the IMEI/serials) and why, 3 check, 4 save.
 * Saving uses the same stock movement as Inventory > Adjust, so counts, serials and history stay as before.
 * Switch: RA_STOCK_WIZARD_ENABLED (off: every route here is 404). Owners and managers only.
 */
class RaStockWizardController extends Controller
{
    public const REASONS = ['purchase' => 'New stock bought in', 'opening_stock' => 'Stock I already had (first count)', 'return' => 'Returned to stock'];

    private function shop(Request $r): int
    {
        abort_unless(config('ra_pos_tools.stock_wizard'), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_status === 'active' && $u->ra_shop_id && in_array($u->ra_role, ['owner', 'manager'], true), 403);
        $shop = (int) $u->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        return $shop;
    }

    private function branches(Request $r)
    {
        return RaBranch::availableTo($r->user())->orderBy('name')->get(['id', 'name']);
    }

    private function product(int $shop, $id): object
    {
        $p = DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', (int) $id)->first(['id', 'name', 'sku', 'barcode', 'serialized']);
        abort_unless($p, 404, 'Product not found in your shop.');
        return $p;
    }

    public function start(Request $r)
    {
        $shop = $this->shop($r);
        $q = is_string($r->query('q')) ? mb_substr(trim($r->query('q')), 0, 120) : '';
        $product = $r->query('product') ? $this->product($shop, $r->query('product')) : null;
        $results = collect();
        if (!$product && $q !== '') {
            // Cameras may read a 12-digit UPC as 13 digits with a 0 in front, or the other way round. Both are the same barcode.
            $codes = [$q];
            if (preg_match('/^0\d{12}$/', $q)) $codes[] = substr($q, 1); elseif (preg_match('/^\d{12}$/', $q)) $codes[] = '0'.$q;
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
            $results = DB::table('ra_products')->where('ra_shop_id', $shop)
                ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('sku', 'like', $like)->orWhereIn('barcode', $codes))
                ->orderBy('name')->limit(25)->get(['id', 'name', 'sku', 'barcode', 'serialized']);
        }
        $branches = $this->branches($r);
        return view('ra.stock_wizard', ['step' => $product ? 2 : 1, 'q' => $q, 'results' => $results, 'product' => $product, 'branches' => $branches,
            'reasons' => self::REASONS, 'in' => $r->old() ?: []]);
    }

    private function validated(Request $r, int $shop): array
    {
        $d = $r->validate([
            'product_id' => 'required|integer|min:1',
            'branch_id' => 'required|integer|min:1',
            'quantity' => 'nullable|integer|min:1|max:10000',
            'serials' => 'nullable|string|max:20000',
            'reason' => ['required', Rule::in(array_keys(self::REASONS))],
            'box_number' => 'nullable|string|max:40',
            'row_number' => 'nullable|string|max:40',
        ]);
        $p = $this->product($shop, $d['product_id']);
        $branch = $this->branches($r)->firstWhere('id', (int) $d['branch_id']);
        if (!$branch) throw ValidationException::withMessages(['branch_id' => 'Choose one of your branches.']);
        $serials = [];
        if ($p->serialized) {
            $serials = array_values(array_unique(array_filter(array_map(fn ($s) => mb_substr(trim($s), 0, 120), preg_split('/[\r\n,]+/', (string) ($d['serials'] ?? ''))))));
            if (!$serials) throw ValidationException::withMessages(['serials' => 'Scan or type each IMEI/serial, one per line.']);
            if (count($serials) > 500) throw ValidationException::withMessages(['serials' => 'Add up to 500 serials at a time.']);
            $taken = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('serial', $serials)->pluck('serial')->all();
            $taken = array_merge($taken, array_filter($serials, fn ($s) => \App\Services\RaScanStock::taken($shop, $s)));
            if ($taken) throw ValidationException::withMessages(['serials' => 'Already in your stock: '.implode(', ', array_slice($taken, 0, 10)).'.']);
        } elseif (empty($d['quantity'])) {
            throw ValidationException::withMessages(['quantity' => 'Enter how many you are adding.']);
        }
        return ['product' => $p, 'branch' => $branch, 'quantity' => $p->serialized ? count($serials) : (int) $d['quantity'], 'serials' => $serials,
            'reason' => $d['reason'], 'box_number' => trim((string) ($d['box_number'] ?? '')), 'row_number' => trim((string) ($d['row_number'] ?? ''))];
    }

    public function check(Request $r)
    {
        $shop = $this->shop($r);
        $v = $this->validated($r, $shop);
        $now = (int) DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $v['branch']->id)->where('ra_product_id', $v['product']->id)->value('quantity');
        return view('ra.stock_wizard', ['step' => 3, 'v' => $v, 'now' => $now, 'reasons' => self::REASONS, 'product' => $v['product']]);
    }

    public function save(Request $r)
    {
        $shop = $this->shop($r);
        $v = $this->validated($r, $shop);
        $loc = array_filter(['box_number' => $v['box_number'], 'row_number' => $v['row_number']], fn ($x) => $x !== '');
        DB::transaction(function () use ($r, $shop, $v, $loc) {
            $base = ['product_id' => $v['product']->id, 'reason' => $v['reason']] + $loc;
            if ($v['serials']) {
                foreach ($v['serials'] as $serial) RaStockCount::adjust($shop, (int) $v['branch']->id, (int) $r->user()->id, $base + ['change' => 1, 'serial' => $serial]);
            } else {
                RaStockCount::adjust($shop, (int) $v['branch']->id, (int) $r->user()->id, $base + ['change' => $v['quantity']]);
            }
        });
        return redirect()->route('ra.stock-wizard')->with('message', 'Added '.$v['quantity'].' × '.$v['product']->name.' to '.$v['branch']->name.'.');
    }
}
