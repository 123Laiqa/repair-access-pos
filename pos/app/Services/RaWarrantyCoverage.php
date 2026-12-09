<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Repair warranty coverage dates and eligible claim assignees. */
final class RaWarrantyCoverage
{
    /**
     * Coverage starts when the device was collected; if no collection is
     * recorded, when the repair was completed. Ends after warranty_days.
     */
    public function forRepair(object $repair, ?CarbonImmutable $on = null): array
    {
        $on ??= CarbonImmutable::now();
        $start = null; $basis = null;
        if (Schema::hasTable('ra_repair_handovers')) {
            $h = DB::table('ra_repair_handovers')->where('ra_repair_id', $repair->id)->where('ra_shop_id', $repair->ra_shop_id)->value('created_at');
            if ($h) { $start = CarbonImmutable::parse($h); $basis = 'collected'; }
        }
        if (!$start) {
            $done = DB::table('ra_repair_events')->where('ra_repair_id', $repair->id)->whereIn('new_status', ['completed', 'collected'])
                ->orderBy('id')->value('created_at');
            if ($done) { $start = CarbonImmutable::parse($done); $basis = 'completed'; }
        }
        $days = (int) ($repair->warranty_days ?? 0);
        if (!$start) return ['warranty_days' => $days, 'warranty_starts_on' => null, 'warranty_ends_on' => null, 'coverage_basis' => null, 'within_warranty' => null];
        $ends = $start->startOfDay()->addDays($days);
        return ['warranty_days' => $days, 'warranty_starts_on' => $start->toDateString(), 'warranty_ends_on' => $ends->toDateString(),
            'coverage_basis' => $basis, 'within_warranty' => $on->startOfDay()->lte($ends)];
    }

    /** Owners, plus managers and technicians who work at the claim's branch. */
    public function assertAssignee(int $shop, int $branch, int $user): void
    {
        $u = DB::table('users')->where('id', $user)->where('ra_shop_id', $shop)->where('ra_status', 'active')->whereNull('deleted_at')->first();
        $ok = $u && ($u->ra_role === 'owner' || (in_array($u->ra_role, ['manager', 'technician'], true)
            && DB::table('ra_branch_user')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('user_id', $user)->exists()));
        if (!$ok) throw ValidationException::withMessages(['assigned_to' => 'Choose an active owner, manager or technician at this branch.']);
    }

    public function assignees(int $shop, int $branch): array
    {
        return DB::table('users')->where('ra_shop_id', $shop)->where('ra_status', 'active')->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('ra_role', 'owner')->orWhere(fn ($q) => $q->whereIn('ra_role', ['manager', 'technician'])
                ->whereIn('id', DB::table('ra_branch_user')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->select('user_id'))))
            ->orderBy('name')->get(['id', 'name', 'ra_role'])->map(fn ($u) => (array) $u)->all();
    }
}
