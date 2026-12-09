<?php
namespace App\Http\Controllers;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Support\RaStockLocationHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RaW79TransferDetailController extends Controller
{
    public function show(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, ['owner', 'manager'], true), 403);
        $shop = (int) $user->ra_shop_id;
        abort_unless(RaShop::whereKey($shop)->where('status', 'approved')->exists(), 403);
        if (!Schema::hasTable('ra_stock_transfers')) {
            abort(503, 'Stock transfer schema not yet available.');
        }
        $transfer = DB::table('ra_stock_transfers')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($transfer, 404);
        $branchQuery = RaBranch::where('ra_shop_id', $shop)->where('is_active', true);
        if ($user->ra_role === 'manager') {
            $branchQuery->whereHas('employees', fn ($query) => $query->where('users.id', $user->id)
                ->where('ra_branch_user.ra_shop_id', $shop));
        }
        $allowed = $branchQuery->pluck('id')->map(fn ($id) => (int) $id)->all();
        abort_unless(in_array((int) $transfer->source_branch_id, $allowed, true)
            || in_array((int) $transfer->destination_branch_id, $allowed, true), 403);
        $branches = RaStockLocationHistory::forShop($shop)
            ->whereIn('id', [(int) $transfer->source_branch_id, (int) $transfer->destination_branch_id])
            ->get()->keyBy('id');
        $product = DB::table('ra_products')->where('ra_shop_id', $shop)
            ->where('id', $transfer->ra_product_id)->first();
        abort_unless($product, 404);
        $raw = json_decode($transfer->serials_json ?: '[]', true);
        $serials = is_array($raw) ? array_values(array_filter($raw, 'is_string')) : [];
        // These are the current stock figures, not historical balances from the transfer time.
        $stocks = DB::table('ra_stocks')->where('ra_shop_id', $shop)
            ->where('ra_product_id', $transfer->ra_product_id)
            ->whereIn('ra_branch_id', $allowed)
            ->get()->keyBy('ra_branch_id');
        foreach ([(int) $transfer->source_branch_id, (int) $transfer->destination_branch_id] as $branchId) {
            if (!in_array($branchId, $allowed, true)) {
                $closed = $branches->get($branchId)?->retired_at !== null;
                $stocks->put($branchId, (object) ['quantity' => $closed ? 'Branch closed' : 'Restricted']);
            }
        }
        return view('ra.operations.w79-transfer-detail', compact('transfer', 'branches', 'product', 'serials', 'stocks'));
    }
}
