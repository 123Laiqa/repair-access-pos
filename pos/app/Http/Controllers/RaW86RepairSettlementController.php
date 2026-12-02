<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** W86 is a read-only settlement evidence screen; NEVER asserts payment based on customer matching. */
class RaW86RepairSettlementController extends Controller
{
    public function show(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active' && !$user->trashed(), 403);
        abort_unless(in_array($user->ra_role, ['owner','manager','cashier'], true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $user->ra_shop_id)->where('status', 'approved')->exists(), 403);
        $ticket = DB::table('ra_repairs')->where('id', $id)->where('ra_shop_id', $user->ra_shop_id)->first();
        abort_unless($ticket, 404);
        $branch = DB::table('ra_branches')->where('id', $ticket->ra_branch_id)
            ->where('ra_shop_id', $user->ra_shop_id)->where('is_active', 1)->first();
        abort_unless($branch, 403);
        if ($user->ra_role !== 'owner') {
            abort_unless(DB::table('ra_branch_user')->where('ra_shop_id', $user->ra_shop_id)
                ->where('ra_branch_id', $ticket->ra_branch_id)->where('user_id', $user->id)->exists(), 403);
        }

        $latestQuote = null;
        if (Schema::hasTable('ra_repair_quote_versions')) {
            $latestQuote = \App\Support\RaQuoteValidity::versions(['version', 'amount_pence', 'created_at'])
                ->where('ra_shop_id', $ticket->ra_shop_id)->where('ra_branch_id', $ticket->ra_branch_id)
                ->where('ra_repair_id', $ticket->id)->orderByDesc('id')
                ->first();
        }
        $parts = null;
        if (Schema::hasTable('ra_repair_parts')) {
            $parts = DB::table('ra_repair_parts')->where('ra_shop_id', $ticket->ra_shop_id)
                ->where('ra_branch_id', $ticket->ra_branch_id)->where('ra_repair_id', $ticket->id)
                ->selectRaw('COUNT(*) as line_count, COALESCE(SUM(quantity),0) as unit_count')->first();
        }
        $linkedSale = false;
        // Deliberately no inference via customer/branch/name, and no sales/payment values read.
        // W85 found no explicit repair -> sale/payment reference supported by current schema.
        $schema = [
            'repairs' => Schema::hasTable('ra_repairs'),
            'sales' => Schema::hasTable('ra_sales'),
            'payments' => Schema::hasTable('ra_payments'),
            'handover' => Schema::hasTable('ra_repair_handovers'),
        ];
        return view('ra.operations.w86_repair_settlement', compact('ticket', 'branch', 'latestQuote', 'parts', 'linkedSale', 'schema'));
    }
}
