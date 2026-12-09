<?php

namespace App\Support;

use App\Models\{RaBranch, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class RaRepairEvidenceAccess
{
    public static function repair(Request $request, int $id): object
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, ['owner', 'manager', 'cashier'], true), 403);
        $shop = (int) $user->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        abort_unless(RaShopFeatures::allows($shop, 'retail-repairs'), 403);
        $repair = DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($repair, 404);
        abort_unless(RaBranch::availableTo($user)->whereKey($repair->ra_branch_id)->exists(), 403);
        abort_unless(DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $repair->ra_customer_id)->exists(),
            409, 'Repair customer belongs to a different shop.');
        return $repair;
    }

    public static function canRecord(User $user, bool $identity = false): bool
    {
        // Managers already record physical identity evidence in their assigned branch.
        return $user->ra_role === 'owner' || ($identity && $user->ra_role === 'manager')
            || (in_array($user->ra_role, ['manager', 'cashier'], true) && config('ra_financial.actions_enabled', false));
    }
}
