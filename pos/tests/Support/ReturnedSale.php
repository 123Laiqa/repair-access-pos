<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Synthetic rows for a sale that was fully returned, inspected, refunded and credited, so a replacement sale can start. */
final class ReturnedSale
{
    public static function make(int $sale, int $user): int
    {
        $s = DB::table('ra_sales')->find($sale); $t = ['created_at' => now(), 'updated_at' => now()]; $shop = ['ra_shop_id' => $s->ra_shop_id];
        $return = DB::table('ra_sale_returns')->insertGetId($shop + ['ra_branch_id' => $s->ra_branch_id, 'ra_sale_id' => $sale, 'created_by' => $user, 'approved_by' => $user, 'status' => 'approved', 'reason' => 'Sample return', 'approved_at' => now()] + $t);
        $gross = $vat = 0;
        foreach (DB::table('ra_sale_lines')->where('ra_sale_id', $sale)->get() as $l) {
            $line = DB::table('ra_sale_return_lines')->insertGetId(['ra_sale_return_id' => $return, 'ra_sale_line_id' => $l->id, 'quantity' => $l->quantity, 'amount_pence' => $l->line_pence, 'vat_pence' => $l->vat_pence, 'restock' => true, 'condition' => 'good'] + $t);
            DB::table('ra_return_condition_checks')->insert($shop + ['ra_sale_return_line_id' => $line, 'inspected_by' => $user, 'condition' => 'good'] + $t);
            DB::table('ra_return_inspections')->insert($shop + ['ra_sale_return_line_id' => $line, 'inspected_by' => $user, 'disposition' => 'restock', 'condition' => 'good'] + $t);
            $gross += $l->line_pence; $vat += $l->vat_pence;
        }
        $scope = $shop + ['ra_branch_id' => $s->ra_branch_id, 'ra_sale_id' => $sale, 'ra_sale_return_id' => $return];
        $refund = DB::table('ra_sale_refunds')->insertGetId($scope + ['amount_pence' => $gross, 'method' => 'cash', 'status' => 'completed', 'reason' => 'Sample return', 'idempotency_key' => (string) Str::uuid(), 'completed_at' => now()] + $t);
        DB::table('ra_credit_notes')->insert($scope + ['ra_sale_refund_id' => $refund, 'total_pence' => $gross, 'vat_pence' => $vat, 'net_pence' => $gross - $vat, 'issued_at' => now()] + $t);

        return $return;
    }
}
