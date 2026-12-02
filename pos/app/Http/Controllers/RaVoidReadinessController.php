<?php
namespace App\Http\Controllers;

use App\Models\{RaShop, RaBranch};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Review or withdraw a request; settled sales are reversed through Returns. */
class RaVoidReadinessController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active'
            && !$user->trashed() && in_array($user->ra_role, ['owner','manager'], true), 403);
        $shop = (int) $user->ra_shop_id;
        abort_unless(RaShop::whereKey($shop)->where('status', 'approved')->exists(), 403);
        foreach (['ra_sales','ra_sale_voids','ra_sale_returns','ra_sale_refunds','ra_branches'] as $table) {
            abort_unless(Schema::hasTable($table), 503, 'F22 financial schema unavailable.');
        }
        $branches = RaBranch::where('ra_shop_id',$shop)->where('is_active',true);
        if ($user->ra_role !== 'owner') {
            $branches->whereHas('employees', fn ($q) => $q->where('users.id', $user->id));
        }
        $branchIds = $branches->pluck('id')->map(fn($id)=>(int)$id)->all();
        $records = collect();
        if (count($branchIds)) {
            $records = DB::table('ra_sale_voids as v')
                ->join('ra_sales as s', 's.id', '=', 'v.ra_sale_id')
                ->join('ra_branches as b', 'b.id', '=', 's.ra_branch_id')
                ->where('v.ra_shop_id',$shop)->where('s.ra_shop_id',$shop)
                ->where('b.ra_shop_id', $shop)
                ->whereIn('s.ra_branch_id', $branchIds)
                ->select('v.id','v.ra_sale_id','v.status','v.reason','v.created_at',
                    's.ra_branch_id','b.name as branch_name','s.total_pence','s.paid_pence','s.status as sale_status')
                ->orderByDesc('v.id')->limit(100)->get();
        }
        $ids = $records->pluck('ra_sale_id')->all();
        $returnCounts = count($ids) ? DB::table('ra_sale_returns')
            ->where('ra_shop_id',$shop)->whereIn('ra_sale_id',$ids)
            ->whereNotIn('status',['rejected'])->select('ra_sale_id')
            ->selectRaw('COUNT(*) AS number_of_returns')->groupBy('ra_sale_id')
            ->pluck('number_of_returns','ra_sale_id') : collect();
        $refundCounts = count($ids) ? DB::table('ra_sale_refunds')
            ->where('ra_shop_id',$shop)->whereIn('ra_sale_id',$ids)
            ->select('ra_sale_id')->selectRaw('COUNT(*) AS number_of_refunds')
            ->groupBy('ra_sale_id')->pluck('number_of_refunds','ra_sale_id') : collect();
        $items = $records->map(function ($v) use ($returnCounts,$refundCounts) {
            $v->return_count = (int)($returnCounts[$v->ra_sale_id] ?? 0);
            $v->refund_count = (int)($refundCounts[$v->ra_sale_id] ?? 0);
            $v->review_note = $v->status === 'cancelled' ? 'Request withdrawn; original sale retained.'
                : ($v->return_count || $v->refund_count
                    ? 'Check the existing return or refund before starting another.'
                    : 'Use Returns to record returned items and any refund.');
            return $v;
        });
        return view('ra.financial.void-readiness', [
            'items' => $items,
            'flagged' => $items->filter(fn($v)=>$v->return_count || $v->refund_count)->count(),
        ]);
    }

    public function cancel(Request $request, int $id)
    {
        $user = $request->user();
        abort_unless($user && $user->ra_shop_id && $user->ra_status === 'active'
            && !$user->trashed() && $user->ra_role === 'owner', 403);
        $shop = (int) $user->ra_shop_id;
        abort_unless(RaShop::whereKey($shop)->where('status', 'approved')->exists(), 403);
        abort_unless(config('ra_financial.actions_enabled', false), 403, 'Financial actions are locked.');
        $data = $request->validate(['reason' => 'required|string|min:5|max:500']);
        $reason = trim($data['reason']);
        abort_unless(mb_strlen($reason) >= 5, 422, 'Enter a reason for withdrawing this request.');
        $reference = DB::table('ra_sale_voids')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($reference, 404);
        $result = DB::transaction(function () use ($request, $shop, $id, $reference, $reason) {
            // Same sale-first order as returns/refunds, followed by the request.
            $sale = DB::table('ra_sales')->where('ra_shop_id', $shop)
                ->where('id', $reference->ra_sale_id)->lockForUpdate()->first();
            abort_unless($sale, 404);
            abort_unless(RaBranch::whereKey($sale->ra_branch_id)->where('ra_shop_id', $shop)
                ->where('is_active', true)->exists(), 403);
            $record = DB::table('ra_sale_voids')->where('ra_shop_id', $shop)
                ->where('id', $id)->where('ra_sale_id', $sale->id)->lockForUpdate()->first();
            abort_unless($record, 404);
            if ($record->status === 'cancelled') {
                return ['void_request_id' => $id, 'status' => 'cancelled', 'replayed' => true];
            }
            abort_unless($record->status === 'pending', 409, 'Only a pending request can be withdrawn.');
            DB::table('ra_sale_voids')->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert([
                'ra_shop_id' => $shop, 'actor_id' => $request->user()->id,
                'action' => 'sale_void.cancelled',
                'details' => json_encode(['sale_id' => (int) $sale->id, 'void_id' => $id,
                    'reason' => $reason, 'previous_status' => 'pending'], JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            return ['void_request_id' => $id, 'status' => 'cancelled', 'replayed' => false];
        }, 3);
        if ($request->expectsJson()) {
            return response()->json($result + ['sale_unchanged' => true, 'external_transfer_performed' => false]);
        }
        return redirect()->route('ra.financial.void-readiness')
            ->with('financial_success', 'Void request withdrawn. The original sale and payment remain recorded.');
    }
}
