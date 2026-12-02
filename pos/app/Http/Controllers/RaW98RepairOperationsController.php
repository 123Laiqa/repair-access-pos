<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Route;

/** W98: Ten tenant/active-branch-scoped, read-only repair operational queues. */
final class RaW98RepairOperationsController extends Controller
{
    private const TOOLS = [
        'awaiting' => ['Awaiting approval / pending', 'Repairs waiting for intake or customer decision'],
        'active' => ['Active diagnosis & work', 'Repairs being diagnosed or repaired'],
        'completed' => ['Completed repairs', 'Completed jobs for management review; not proof of handover'],
        'overdue' => ['Overdue repairs', 'Past due date, excluding completed/cancelled jobs'],
        'due-soon' => ['Due in seven days', 'Scheduled for the coming week'],
        'unassigned' => ['Unassigned technician queue', 'Repairs without an assigned staff member'],
        'missing-quote' => ['Missing / zero quote', 'Jobs with no priced quote yet'],
        'missing-draft' => ['Missing internal invoice draft', 'Tickets without a W94 internal draft snapshot'],
        'receipt-pending' => ['Pending receipt evidence review', 'Tickets with W95 pending_review entries'],
        'reversal-pending' => ['Pending reversal evidence review', 'Tickets with W96 pending_review entries'],
    ];

    public function show(Request $request, ?string $tool = null)
    {
        $u = $request->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && !$u->trashed(), 403);
        abort_unless(in_array($u->ra_role, ['owner', 'manager'], true), 403);
        $shop = (int)$u->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        $branchIds = DB::table('ra_branches')->where('ra_shop_id', $shop)
            ->where('is_active', 1)->pluck('id')->map(fn ($v) => (int)$v)->all();
        if ($u->ra_role === 'manager') {
            $assigned = DB::table('ra_branch_user')->where('ra_shop_id', $shop)
                ->where('user_id', $u->id)->pluck('ra_branch_id')->map(fn ($v) => (int)$v)->all();
            $branchIds = array_values(array_intersect($branchIds, $assigned));
        }
        $tools = self::TOOLS;
        if ($tool !== null) abort_unless(array_key_exists($tool, $tools), 404);
        // No active assigned branch => empty result; never fall back to a broader query.
        $selectedBranch = trim((string)$request->query('branch', ''));
        if ($selectedBranch !== '') {
            abort_unless(ctype_digit($selectedBranch) && in_array((int)$selectedBranch, $branchIds, true), 403);
            $branchIds = [(int)$selectedBranch];
        }
        $rows = collect(); $counts = []; $unavailable = false;
        $base = static fn () => DB::table('ra_repairs')
            ->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branchIds);
        $apply = function ($q, string $key) use (&$unavailable) {
            switch ($key) {
                case 'awaiting': $q->whereIn('status', ['pending', 'waiting_approval', 'awaiting_approval']); break;
                case 'active': $q->whereIn('status', ['diagnosing', 'in_progress', 'in-progress']); break;
                case 'completed': $q->where('status', 'completed'); break;
                case 'overdue': $q->whereNotNull('due_date')->whereDate('due_date', '<', now()->toDateString())->whereNotIn('status', ['completed', 'cancelled']); break;
                case 'due-soon': $q->whereDate('due_date', '>=', now()->toDateString())->whereDate('due_date', '<=', now()->addDays(7)->toDateString())->whereNotIn('status', ['completed','cancelled']); break;
                case 'unassigned': $q->whereNull('assigned_to')->whereNotIn('status', ['completed','cancelled']); break;
                case 'missing-quote': $q->where('quote_pence', '<=', 0); break;
                case 'missing-draft':
                    if (!Schema::hasTable('ra_repair_invoice_drafts')) { $unavailable = true; $q->whereRaw('1=0'); break; }
                    $q->whereNotExists(function ($sq) { $sq->selectRaw('1')->from('ra_repair_invoice_drafts as d')->whereColumn('d.ra_repair_id', 'ra_repairs.id')->whereColumn('d.ra_shop_id','ra_repairs.ra_shop_id')->whereColumn('d.ra_branch_id', 'ra_repairs.ra_branch_id'); }); break;
                case 'receipt-pending':
                    if (!Schema::hasTable('ra_repair_receipt_reviews')) { $unavailable = true; $q->whereRaw('1=0'); break; }
                    $q->whereExists(function ($sq) { $sq->selectRaw('1')->from('ra_repair_receipt_reviews as p')->whereColumn('p.ra_repair_id','ra_repairs.id')->whereColumn('p.ra_shop_id','ra_repairs.ra_shop_id')->whereColumn('p.ra_branch_id','ra_repairs.ra_branch_id')->where('p.status','pending_review'); }); break;
                case 'reversal-pending':
                    if (!Schema::hasTable('ra_repair_receipt_reversal_evidence')) { $unavailable = true; $q->whereRaw('1=0'); break; }
                    $q->whereExists(function ($sq) { $sq->selectRaw('1')->from('ra_repair_receipt_reversal_evidence as v')->whereColumn('v.ra_repair_id','ra_repairs.id')->whereColumn('v.ra_shop_id','ra_repairs.ra_shop_id')->whereColumn('v.ra_branch_id','ra_repairs.ra_branch_id')->where('v.status','pending_review'); }); break;
            }
            return $q;
        };
        if ($tool !== null) {
            $q = $apply($base(), $tool);
            $rows = $q->orderByDesc('id')->limit(100)->get(['id','ra_branch_id','status','device_brand','device_model','quote_pence','assigned_to','due_date','created_at']);
        } else {
            foreach (array_keys($tools) as $key) {
                $q = $apply($base(), $key);
                $counts[$key] = $q->count();
            }
        }
        return view('ra.operations.w98_repair_operations', compact('tool', 'tools', 'rows', 'counts', 'selectedBranch', 'unavailable'));
    }
}
