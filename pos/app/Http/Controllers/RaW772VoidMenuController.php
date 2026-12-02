<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** W77.2: readonly, tenant-scoped index. No mutation; never autoselect a sale. */
final class RaW772VoidMenuController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_role === 'owner' && $user->ra_status === 'active' && !$user->trashed() && $user->ra_shop_id, 403);
        $shopId = (int) $user->ra_shop_id;
        abort_unless(RaShop::whereKey($shopId)->where('status', 'approved')->exists(), 403);
        foreach (['ra_sales','ra_branches'] as $table) abort_unless(Schema::hasTable($table), 503);
        $branchIds = DB::table('ra_branches')->where('ra_shop_id', $shopId)->where('is_active', true)->pluck('id');
        $sales = DB::table('ra_sales')
            ->where('ra_shop_id', $shopId)
            ->whereIn('ra_branch_id', $branchIds)
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id','ra_branch_id','status','total_pence','created_at']);
        return view('ra.financial.w772-void-menu', ['sales'=>$sales]);
    }
}
