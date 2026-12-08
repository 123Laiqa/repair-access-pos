<?php

namespace App\Support;

use App\Models\RaBranch;
use App\Models\RaShop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class RaCounterBookingAccess
{
    public static function branches(Request $request): Builder
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed()
            && in_array($user->ra_role, ['owner', 'manager', 'cashier', 'technician'], true), 403);
        abort_unless(RaShop::whereKey($user->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return RaBranch::availableTo($user);
    }

    public static function branch(Request $request, int $id): RaBranch
    {
        $branch = self::branches($request)->whereKey($id)->first();
        abort_unless($branch, 403, 'This branch is not assigned to your account.');
        return $branch;
    }
}
