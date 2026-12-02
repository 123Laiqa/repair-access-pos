<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** T17 Phase 5A: informational-only ledger. NEVER writes financial records. */
class RaTradePaymentLedgerController extends Controller
{
    private function guard(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && $user->ra_role === 'super_admin' && $user->ra_status === 'active' && !$user->trashed(),403);
        foreach (['ra_trade_invoices','ra_trade_invoice_payments','ra_trade_jobs','ra_trade_finance_audit'] as $table) {
            abort_unless(Schema::hasTable($table),503,'Trade finance schema missing.');
        }
    }

    private function query()
    {
        return DB::table('ra_trade_invoices as i')
            ->leftJoin('ra_trade_jobs as j','j.id','=','i.job_id')
            ->leftJoin(DB::raw('(SELECT invoice_id, SUM(amount_pence) AS recorded_pence, COUNT(*) AS payment_count FROM ra_trade_invoice_payments GROUP BY invoice_id) as p'), 'p.invoice_id','=','i.id')
            ->select('i.*','j.repair_name','j.device_type',DB::raw('COALESCE(p.recorded_pence,0) AS recorded_pence'),DB::raw('COALESCE(p.payment_count,0) AS payment_count'));
    }

    public function index(Request $request)
    {
        $this->guard($request);
        $filter = $request->query('status','all');
        if (!in_array($filter,['all','draft','issued','paid','void'],true)) $filter = 'all';
        $query = $this->query();
        if ($filter === 'draft') $query->where('i.status','draft');
        if ($filter === 'issued') $query->whereIn('i.status',['issued','partially_paid']);
        if ($filter === 'paid') $query->where('i.status','paid');
        if ($filter === 'void') $query->whereIn('i.status',['void','voided','cancelled']);
        $invoices = $query->orderByDesc('i.id')->paginate(30)->withQueryString();
        return view('ra.trade.payment_ledger_index',compact('invoices','filter'));
    }

    public function show(Request $request,int $invoiceId)
    {
        $this->guard($request);
        $invoice = $this->query()->where('i.id',$invoiceId)->first();
        abort_unless($invoice,404);
        $payments = DB::table('ra_trade_invoice_payments')->where('invoice_id',$invoiceId)->orderByDesc('paid_at')->orderByDesc('id')->get();
        $audit = DB::table('ra_trade_finance_audit')->where('entity_type','invoice')->where('entity_id',$invoiceId)->orderByDesc('id')->limit(30)->get();
        return view('ra.trade.payment_ledger_show',compact('invoice','payments','audit'));
    }
}
