<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only T17 preview. Never creates legal invoices, fee snapshots or payments. */
class RaTradeInvoicePreviewController extends Controller
{
    private function guard(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && $user->ra_role === 'super_admin' && $user->ra_status === 'active' && !$user->trashed(), 403);
        foreach (['ra_trade_jobs','ra_trade_fee_rules','ra_trade_invoices','ra_trade_commissions'] as $table) {
            abort_unless(Schema::hasTable($table), 503, 'T17 finance foundation not installed.');
        }
    }

    public function index(Request $request)
    {
        $this->guard($request);
        $jobs = DB::table('ra_trade_jobs as j')
            ->join('ra_trade_provider_applications as p', 'p.id', '=', 'j.provider_application_id')
            ->leftJoin('ra_shops as s', 's.id', '=', 'j.sender_shop_id')
            ->select('j.id','j.status','j.pricing_type','j.created_at','j.closed_at',
                     'j.repair_name','j.device_type','p.business_name as provider_name','s.name as sender_name')
            ->orderByDesc('j.id')->paginate(30);
        return view('ra.trade.invoice_preview_index', compact('jobs'));
    }

    public function show(Request $request, int $jobId)
    {
        $this->guard($request);
        $job = DB::table('ra_trade_jobs as j')
            ->join('ra_trade_provider_applications as p', 'p.id', '=', 'j.provider_application_id')
            ->leftJoin('ra_shops as s', 's.id', '=', 'j.sender_shop_id')
            ->where('j.id', $jobId)
            ->select('j.*','p.business_name as provider_name','s.name as sender_name')
            ->first();
        abort_unless($job, 404);

        $isCompleted = $job->status === 'completed';
        $repair = $job->pricing_type === 'fixed' ? $job->service_price_pence : $job->quote_price_pence;
        $repair = $repair === null ? null : (int)$repair;
        $delivery = (int)$job->method_charge_pence;
        $serviceTotal = $repair === null ? null : $repair + $delivery;

        // Preview using the rule effective at job completion; do not apply today's rate retroactively.
        $asOf = $job->closed_at;
        $rule = null;
        if ($isCompleted && $asOf) {
            $candidates = DB::table('ra_trade_fee_rules')
                ->where('active', 1)
                ->where('effective_from', '<=', $asOf)
                ->where(function ($q) use ($asOf) { $q->whereNull('effective_until')->orWhere('effective_until', '>', $asOf); })
                ->where(function ($q) use ($job) { $q->whereNull('provider_application_id')->orWhere('provider_application_id', $job->provider_application_id); })
                ->orderByDesc('effective_from')->orderByDesc('id')->get();
            $rule = $candidates->first(fn($r) => (int)($r->provider_application_id ?? 0) === (int)$job->provider_application_id)
                ?? $candidates->first(fn($r) => $r->provider_application_id === null);
        }
        $commission = ($rule && $repair !== null) ? intdiv($repair * (int)$rule->rate_basis_points + 5000, 10000) : null;
        $existingInvoices = DB::table('ra_trade_invoices')->where('job_id', $job->id)->get(['id','invoice_type','status','invoice_number']);
        $existingCommission = DB::table('ra_trade_commissions')->where('job_id',$job->id)->first(['id','status']);
        return view('ra.trade.invoice_preview_show', compact('job','isCompleted','repair','delivery','serviceTotal','asOf','rule','commission','existingInvoices','existingCommission'));
    }
}
