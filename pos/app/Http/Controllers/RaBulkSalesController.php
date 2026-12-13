<?php

namespace App\Http\Controllers;

use App\Models\{RaBranch, RaShop};
use App\Services\RaCheckoutDrafts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 0104 bulk sales: check a pasted or scanned list of IMEIs against one branch,
 * and keep per-staff saved carts. Nothing here reserves stock or records a sale:
 * the sale is still posted, and re-checked, by the normal checkout.
 */
class RaBulkSalesController extends Controller
{
    public const MAX_SERIALS = 50;

    public function __construct(private RaCheckoutDrafts $drafts) {}

    public function check(Request $request)
    {
        $data = $request->validate([
            'branch_id' => 'required|integer|min:1',
            'serials' => 'required|string|max:8000',
            'in_cart' => 'sometimes|array|max:'.RaCheckoutDrafts::MAX_LINES,
            'in_cart.*' => 'nullable|string|max:120',
        ]);
        $branchId = (int) $data['branch_id'];
        $shopId = $this->access($request, $branchId);
        $tokens = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/u', $data['serials']) ?: []), fn ($t) => $t !== ''));
        if (!$tokens) return response()->json(['message' => 'Paste or scan at least one IMEI or serial.'], 422);
        if (count($tokens) > self::MAX_SERIALS) {
            return response()->json(['message' => 'Check up to '.self::MAX_SERIALS.' IMEIs at a time.'], 422);
        }
        $tokens = array_map(fn ($t) => mb_substr($t, 0, 120), $tokens);
        $key = fn ($v) => mb_strtoupper(trim((string) $v));
        $inCart = array_flip(array_map($key, array_filter($data['in_cart'] ?? [], fn ($v) => trim((string) $v) !== '')));

        $units = DB::table('ra_serial_units as u')->join('ra_products as p', 'p.id', '=', 'u.ra_product_id')
            ->where('u.ra_shop_id', $shopId)->where('p.ra_shop_id', $shopId)->whereIn('u.serial', array_unique($tokens))
            ->get(['u.id', 'u.serial', 'u.status', 'u.ra_branch_id', 'u.ra_product_id', 'p.name', 'p.sku', 'p.price_pence', 'p.is_active', 'p.serialized'])
            ->groupBy('serial');
        $reserved = DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)
            ->where('status', 'reserved')->whereIn('serial', array_unique($tokens))->pluck('serial')->flip();

        // Units held for stock requests or online orders reduce what the branch can sell, per product.
        $productIds = $units->flatten(1)->where('ra_branch_id', $branchId)->pluck('ra_product_id')->unique()->values()->all();
        $sellable = [];
        if ($productIds) {
            $physical = DB::table('ra_stocks')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)
                ->whereIn('ra_product_id', $productIds)->pluck('quantity', 'ra_product_id');
            $held = DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shopId)->where('ra_branch_id', $branchId)
                ->whereIn('ra_product_id', $productIds)->where('status', 'reserved')
                ->groupBy('ra_product_id')->selectRaw('ra_product_id, SUM(quantity) AS held')->pluck('held', 'ra_product_id');
            $holds = \App\Support\RaStockRequestHolds::byProductBranch($shopId, [$branchId], $productIds);
            foreach ($productIds as $pid) {
                $sellable[$pid] = max(0, (int) ($physical[$pid] ?? 0) - (int) ($held[$pid] ?? 0) - (int) ($holds[$pid.':'.$branchId] ?? 0));
            }
        }
        $wanted = [];
        foreach ($data['in_cart'] ?? [] as $s) {
            $u = ($units->get(trim((string) $s)) ?? collect())->firstWhere('ra_branch_id', $branchId);
            if ($u) $wanted[$u->ra_product_id] = ($wanted[$u->ra_product_id] ?? 0) + 1;
        }

        $seen = [];
        $rows = [];
        foreach ($tokens as $serial) {
            $row = ['serial' => $serial, 'status' => 'ok', 'message' => 'Ready to add.'];
            $k = $key($serial);
            $candidates = $units->get($serial) ?? collect();
            $here = $candidates->firstWhere('ra_branch_id', $branchId);
            if (isset($seen[$k])) {
                $row = ['serial' => $serial, 'status' => 'duplicate', 'message' => 'Listed more than once. Only the first is added.'];
            } elseif (isset($inCart[$k])) {
                $row['status'] = 'in_cart'; $row['message'] = 'Already in this cart.';
            } elseif ($candidates->isEmpty()) {
                $row['status'] = 'not_found'; $row['message'] = 'Not found in this shop’s stock.';
            } elseif (!$here) {
                $row['status'] = 'other_branch'; $row['message'] = 'Recorded at another branch. Transfer it before selling here.';
            } elseif ($here->status !== 'in_stock' || !$here->is_active || !$here->serialized) {
                $row['status'] = 'unavailable';
                $row['message'] = $here->status === 'sold' ? 'Already sold.' : 'Not available for sale ('.str_replace('_', ' ', (string) $here->status).').';
            } elseif (isset($reserved[$here->serial])) {
                $row['status'] = 'reserved'; $row['message'] = 'Reserved for an online order.';
            } elseif (($wanted[$here->ra_product_id] ?? 0) + 1 > ($sellable[$here->ra_product_id] ?? 0)) {
                $row['status'] = 'reserved'; $row['message'] = 'No unreserved stock left for this product at this branch.';
            } else {
                $wanted[$here->ra_product_id] = ($wanted[$here->ra_product_id] ?? 0) + 1;
            }
            $seen[$k] = true;
            if ($here && in_array($row['status'], ['ok', 'in_cart', 'reserved', 'unavailable'], true)) {
                $row += ['product_id' => (int) $here->ra_product_id, 'name' => $here->name, 'sku' => $here->sku,
                    'price_pence' => (int) $here->price_pence];
            }
            $rows[] = $row;
        }
        $ok = count(array_filter($rows, fn ($r) => $r['status'] === 'ok'));
        return response()->json(['branch_id' => $branchId, 'ready' => $ok, 'problems' => count($rows) - $ok, 'rows' => $rows])
            ->header('Cache-Control', 'private, no-store');
    }

    public function drafts(Request $request)
    {
        $this->access($request, null);
        return response()->json(['drafts' => $this->drafts->open($request->user(), (int) $request->user()->ra_shop_id)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'branch_id' => 'required|integer|min:1', 'customer_id' => 'nullable|integer|min:1',
            'draft_id' => 'nullable|integer|min:1', 'label' => 'nullable|string|max:80',
            'items' => 'required|array|min:1|max:'.RaCheckoutDrafts::MAX_LINES,
            'items.*.product_id' => 'nullable|integer|min:1', 'items.*.quantity' => 'nullable|integer|min:1|max:100',
            'items.*.serial' => 'nullable|string|max:120',
        ]);
        $shopId = $this->access($request, (int) $data['branch_id']);
        $id = $this->drafts->save($request->user(), $shopId, (int) $data['branch_id'], $data['items'],
            isset($data['customer_id']) ? (int) $data['customer_id'] : null, $data['label'] ?? null,
            isset($data['draft_id']) ? (int) $data['draft_id'] : null);
        if ($request->expectsJson()) return response()->json(['draft_id' => $id, 'message' => 'Cart saved.']);
        return redirect()->route('ra.checkout', ['draft' => $id])->with('message', 'Cart saved. It stays here until you complete or discard it.');
    }

    public function discard(Request $request, int $id)
    {
        $this->access($request, null);
        $this->drafts->discard($request->user(), (int) $request->user()->ra_shop_id, $id);
        if ($request->expectsJson()) return response()->json(['message' => 'Saved cart discarded.']);
        return redirect()->route('ra.checkout')->with('message', 'Saved cart discarded.');
    }

    /**
     * Trade POS: check a pasted list of "SKU, quantity" rows and device IMEIs for one branch, priced from the
     * list that applies (customer, one-sale choice or counter default). Writes nothing; the sale is still
     * posted and re-checked by the normal checkout with its idempotency token.
     */
    public function lines(Request $request)
    {
        $data = $request->validate([
            'branch_id' => 'required|integer|min:1', 'lines' => 'required|string|max:20000',
            'customer_id' => 'nullable|integer|min:1', 'price_list_id' => 'nullable|integer|min:1',
            'in_cart' => 'sometimes|array|max:'.RaCheckoutDrafts::MAX_LINES, 'in_cart.*' => 'nullable|string|max:120',
        ]);
        $shopId = $this->access($request, (int) $data['branch_id']);
        $customer = !empty($data['customer_id']) ? (int) $data['customer_id'] : null;
        if ($customer && !DB::table('ra_customers')->where('ra_shop_id', $shopId)->where('id', $customer)->exists()) abort(404);
        if (!empty($data['price_list_id']) && !in_array($request->user()->ra_role, \App\Services\RaPriceLists::MANAGERS, true)) {
            return response()->json(['message' => 'Only an owner or manager can choose a price list for a sale.'], 403);
        }
        $list = \App\Services\RaPriceLists::available()
            ? \App\Services\RaPriceLists::resolve($shopId, $customer, !empty($data['price_list_id']) ? (int) $data['price_list_id'] : null) : ['list' => null, 'source' => null];
        $out = \App\Services\RaBulkLines::checkSale($shopId, (int) $data['branch_id'], $data['lines'], $list['list'], $data['in_cart'] ?? []);
        if (isset($out['error'])) return response()->json(['message' => $out['error']], 422);
        return response()->json($out + ['price_list' => $list['list'] ? ['id' => (int) $list['list']->id, 'name' => $list['list']->name, 'source' => $list['source']] : null]);
    }

    private function access(Request $request, ?int $branchId): int
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, ['owner', 'manager', 'cashier'], true), 403);
        $shopId = (int) $user->ra_shop_id;
        abort_unless(RaShop::whereKey($shopId)->where('status', 'approved')->exists(), 403);
        if ($branchId === null) return $shopId;
        $branch = RaBranch::where('ra_shop_id', $shopId)->whereKey($branchId)->where('is_active', true);
        if ($user->ra_role !== 'owner') {
            $branch->whereHas('employees', fn ($q) => $q->where('users.id', $user->id)->where('ra_branch_user.ra_shop_id', $shopId));
        }
        abort_unless($branch->exists(), 403, 'Branch is unavailable or not assigned to you.');
        return $shopId;
    }
}
