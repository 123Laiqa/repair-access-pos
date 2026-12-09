<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The branch the signed-in shop user is working at. Stored in the session; always re-checked against current access. */
class RaActiveBranch
{
    public static function allowed(User $u): Collection
    {
        if (!$u->ra_shop_id) return collect();
        try {
            return self::query($u);
        } catch (\Illuminate\Database\QueryException) {
            return collect(); // the header must never break a page (e.g. partial schemas in isolated tests)
        }
    }

    private static function query(User $u): Collection
    {
        $q = DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', 1)->whereNull('deleted_at');
        if ($u->ra_role !== 'owner') $q->whereIn('id', DB::table('ra_branch_user')->where('user_id', $u->id)->pluck('ra_branch_id'));
        return $q->orderBy('name')->get(['id', 'name']);
    }

    public static function id(User $u): ?int
    {
        $allowed = self::allowed($u);
        $chosen = (int) session('ra_active_branch_id');
        if ($chosen && $allowed->contains('id', $chosen)) return $chosen;
        $main = (int) DB::table('ra_shops')->where('id', $u->ra_shop_id)->value('main_branch_id');
        if ($main && $allowed->contains('id', $main)) return $main;
        return $allowed->first()?->id;
    }

    public static function set(User $u, int $branchId): bool
    {
        if (!self::allowed($u)->contains('id', $branchId)) return false;
        session(['ra_active_branch_id' => $branchId]);
        return true;
    }
}
