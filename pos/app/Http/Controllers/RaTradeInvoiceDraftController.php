<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Draft records only. No tax computation, legal issuance, invoice numbers, emails or payments. */
class RaTradeInvoiceDraftController extends Controller
{
    private function guard(Request $r): object
    {
        $u=$r->user();
        abort_unless($u && $u->ra_role==='super_admin' && $u->ra_status==='active' && !$u->trashed(),403);
        foreach(['ra_trade_jobs','ra_trade_invoices','ra_trade_invoice_lines','ra_trade_finance_audit','ra_trade_invoice_issuer_settings'] as $t){
            abort_unless(Schema::hasTable($t),503,'Trade finance schema is missing.');
        }
        return $u;
    }

    public function index(Request $r)
    {
        $this->guard($r);
        $drafts=DB::table('ra_trade_invoices as i')->leftJoin('ra_trade_jobs as j','j.id','=','i.job_id')
          ->where('i.invoice_type','provider_to_sender')->select('i.*','j.repair_name','j.device_type')->orderByDesc('i.id')->paginate(25);
        return view('ra.trade.invoice_drafts_index',compact('drafts'));
    }

    public function show(Request $r,int $invoiceId)
    {
        $this->guard($r);
        $invoice=DB::table('ra_trade_invoices as i')->join('ra_trade_jobs as j','j.id','=','i.job_id')
          ->join('ra_trade_provider_applications as a','a.id','=','j.provider_application_id')
          ->leftJoin('ra_shops as s','s.id','=','j.sender_shop_id')
          ->where('i.id',$invoiceId)->where('i.invoice_type','provider_to_sender')
          ->select('i.*','j.repair_name','j.device_type','j.status as job_status','a.business_name as provider_name','s.name as sender_name')->first();
        abort_unless($invoice,404);
        $lines=DB::table('ra_trade_invoice_lines')->where('invoice_id',$invoiceId)->orderBy('id')->get();
        $issuer=DB::table('ra_trade_invoice_issuer_settings')->where('scope_key','provider:'.$invoice->provider_application_id)->first();
        return view('ra.trade.invoice_draft_show',compact('invoice','lines','issuer'));
    }

    public function store(Request $r,int $jobId)
    {
        $u=$this->guard($r);
        $r->validate(['confirm_draft'=>['required','accepted']]);
        $result=DB::transaction(function()use($jobId,$u){
            $job=DB::table('ra_trade_jobs')->where('id',$jobId)->lockForUpdate()->first();
            abort_unless($job,404);
            abort_unless($job->status==='completed' && $job->closed_at,422,'Only completed jobs can have invoice drafts.');
            $repair=$job->pricing_type==='fixed'?$job->service_price_pence:$job->quote_price_pence;
            abort_unless($repair!==null && (int)$repair>=0 && $job->method_charge_pence!==null && (int)$job->method_charge_pence>=0,422,'Repair and delivery prices must be verified.');
            $existing=DB::table('ra_trade_invoices')->where('job_id',$jobId)->where('invoice_type','provider_to_sender')->first();
            if($existing) return [(int)$existing->id,false];
            $repair=(int)$repair;$delivery=(int)$job->method_charge_pence;
            abort_unless($repair<=100000000 && $delivery<=100000000,422,'Amount outside supported review range.');
            $id=DB::table('ra_trade_invoices')->insertGetId([
              'job_id'=>$jobId,'invoice_type'=>'provider_to_sender','status'=>'draft','invoice_number'=>null,
              'issuer_shop_id'=>DB::table('ra_trade_provider_applications')->where('id',$job->provider_application_id)->value('ra_shop_id'),
              'recipient_shop_id'=>$job->sender_shop_id,'provider_application_id'=>$job->provider_application_id,
              'currency'=>'GBP','subtotal_pence'=>$repair+$delivery,'tax_pence'=>0,'total_pence'=>$repair+$delivery,
              'paid_pence'=>0,'issued_at'=>null,'voided_at'=>null,'created_at'=>now(),'updated_at'=>now()
            ]);
            foreach([['repair',$job->device_type.' — '.$job->repair_name,$repair],['delivery',str_replace('_',' ',ucwords($job->method,'_')),$delivery]] as [$type,$label,$amount]){
                DB::table('ra_trade_invoice_lines')->insert(['invoice_id'=>$id,'line_type'=>$type,'description'=>mb_substr($label,0,255),'quantity'=>1,'unit_price_pence'=>$amount,'line_total_pence'=>$amount,'created_at'=>now(),'updated_at'=>now()]);
            }
            DB::table('ra_trade_finance_audit')->insert(['entity_type'=>'invoice','entity_id'=>$id,'action'=>'draft_created','actor_id'=>$u->id,'metadata'=>json_encode(['job_id'=>$jobId,'repair_pence'=>$repair,'delivery_pence'=>$delivery,'tax_unconfigured'=>true,'number_allocated'=>false]),'created_at'=>now()]);
            return [$id,true];
        },3);
        return redirect()->route('ra.trade.finance.drafts.show',$result[0])->with('message',$result[1]?'Internal draft created. NOT an issued invoice.':'An existing invoice record already exists; no duplicate created.');
    }
}
