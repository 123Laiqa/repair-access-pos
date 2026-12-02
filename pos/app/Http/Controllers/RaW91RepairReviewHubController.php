<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** W91: shop-scoped navigation only. No repair, payment, stock or QC writes. */
final class RaW91RepairReviewHubController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed(), 403);
        abort_unless(in_array($user->ra_role, ['owner','manager'], true), 403);
        $shopId = (int) $user->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shopId)->where('status', 'approved')->exists(), 403);
        $branches = DB::table('ra_branches')->where('ra_shop_id',$shopId)->where('is_active',1)->pluck('id')->map(fn($v)=>(int)$v)->all();
        if ($user->ra_role === 'manager') {
            $assigned = DB::table('ra_branch_user')->where('ra_shop_id',$shopId)->where('user_id',$user->id)->pluck('ra_branch_id')->map(fn($v)=>(int)$v)->all();
            $branches = array_values(array_intersect($branches,$assigned));
        }
        $query = DB::table('ra_repairs')->where('ra_shop_id',$shopId)->whereIn('ra_branch_id', $branches);
        $needle = trim((string)$request->query('repair_id',''));
        if ($needle !== '') {
            abort_unless(ctype_digit($needle) && strlen($needle) <= 18,422);
            $query->where('id', (int)$needle);
        }
        $repairs = $query->orderByDesc('id')->limit(50)->get(['id','ra_branch_id','status','quote_pence']);
        return view('ra.operations.w91_repair_review_hub',compact('repairs','needle'));
    }
}
