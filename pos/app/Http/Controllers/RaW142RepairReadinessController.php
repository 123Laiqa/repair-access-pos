<?php
namespace App\Http\Controllers;

use App\Services\RaW142RepairReadinessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** W142-C: owner/manager scoped, GET-only diagnostic. Never authorizes settlement or handover. */
final class RaW142RepairReadinessController extends Controller
{
    public function show(Request $request, int $id, RaW142RepairReadinessService $service)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active'
            && !$user->trashed() && in_array($user->ra_role, ['owner', 'manager'], true), 403);
        $shopId = (int) $user->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shopId)->where('status', 'approved')->exists(), 403);
        $repair = DB::table('ra_repairs')->where('id', $id)->where('ra_shop_id', $shopId)->first();
        abort_unless($repair, 404);
        $branchId = (int) $repair->ra_branch_id;
        abort_unless(DB::table('ra_branches')->where('id', $branchId)
            ->where('ra_shop_id', $shopId)->where('is_active', 1)->exists(), 403);
        if ($user->ra_role === 'manager') {
            abort_unless(DB::table('ra_branch_user')->where('ra_shop_id', $shopId)
                ->where('ra_branch_id', $branchId)->where('user_id', $user->id)->exists(), 403);
        }
        abort_unless(DB::table('ra_customers')->where('id', $repair->ra_customer_id)
            ->where('ra_shop_id', $shopId)->exists(), 409);
        $diagnostic = $service->evaluate($shopId, $branchId, (int) $repair->id);
        return response()->view('ra.operations.w142_repair_readiness', compact('repair', 'diagnostic'))
            ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
