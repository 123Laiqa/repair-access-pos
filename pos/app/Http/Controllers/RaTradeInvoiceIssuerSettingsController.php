<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
class RaTradeInvoiceIssuerSettingsController extends Controller {
 private function guard(Request $r): object {
  $u=$r->user();
  abort_unless($u && $u->ra_status==='active' && !$u->trashed() && $u->ra_role==='super_admin',403);
  abort_unless(Schema::hasTable('ra_trade_invoice_issuer_settings') && Schema::hasTable('ra_trade_finance_audit'),503);
  return $u;
 }
 public function index(Request $r) {
  $this->guard($r);
  $providers=DB::table('ra_trade_provider_applications')->where('status','approved')->orderBy('business_name')->get(['id','business_name']);
  $settings=DB::table('ra_trade_invoice_issuer_settings')->orderBy('scope_key')->get();
  return view('ra.trade.invoice_issuer_settings',compact('providers','settings'));
 }
 public function store(Request $r) {
  $u=$this->guard($r);
  $d=$r->validate([
   'scope'=>'required|in:platform,provider',
   'provider_application_id'=>'nullable|integer|min:1',
   'legal_name'=>'required|string|min:2|max:200',
   'trading_name'=>'nullable|string|max:200',
   'registered_address'=>'required|string|min:8|max:1000',
   'company_number'=>'nullable|string|max:48',
   'vat_status'=>['required',Rule::in(['unknown','registered','not_registered'])],
   'vat_number'=>'nullable|string|max:32',
   'invoice_prefix'=>'required|string|min:2|max:24|regex:/^[A-Z0-9-]+$/',
  ]);
  $id=$d['scope']==='provider'?(int)($d['provider_application_id']??0):null;
  if($d['scope']==='provider' && (!$id || !DB::table('ra_trade_provider_applications')->where('id',$id)->where('status','approved')->exists())) {
   return back()->withErrors(['provider_application_id'=>'Select an approved provider'])->withInput();
  }
  if($d['vat_status']==='registered' && empty(trim($d['vat_number']??''))) {
   return back()->withErrors(['vat_number'=>'VAT number is required for VAT-registered issuers'])->withInput();
  }
  if($d['vat_status']!=='registered' && !empty(trim($d['vat_number']??''))) {
   return back()->withErrors(['vat_number'=>'Do not enter VAT number unless VAT registered'])->withInput();
  }
  $scope=$id===null?'platform':'provider:'.$id;
  DB::transaction(function()use($u,$d,$scope,$id){
    $old=DB::table('ra_trade_invoice_issuer_settings')->where('scope_key',$scope)->lockForUpdate()->first();
    $fields=[
      'provider_application_id'=>$id,'legal_name'=>trim($d['legal_name']),
      'trading_name'=>trim($d['trading_name']??'')?:null,
      'registered_address'=>trim($d['registered_address']),
      'company_number'=>trim($d['company_number']??'')?:null,
      'vat_status'=>$d['vat_status'],'vat_number'=>trim($d['vat_number']??'')?:null,
      'invoice_prefix'=>$d['invoice_prefix'],'currency'=>'GBP','verified_for_issue'=>false,
      'updated_by'=>$u->id,'updated_at'=>now()
    ];
    if($old){DB::table('ra_trade_invoice_issuer_settings')->where('id',$old->id)->update($fields);$key=$old->id;}
    else {$key=DB::table('ra_trade_invoice_issuer_settings')->insertGetId($fields+['scope_key'=>$scope,'created_at'=>now()]);}
    // Audit avoids embedding potentially sensitive legal contact details.
    DB::table('ra_trade_finance_audit')->insert(['entity_type'=>'invoice_issuer','entity_id'=>$key,'action'=>$old?'configuration_updated':'configuration_created','actor_id'=>$u->id,'metadata'=>json_encode(['scope'=>$scope,'vat_status'=>$d['vat_status'],'prefix'=>$d['invoice_prefix'],'old_configuration_present'=>(bool)$old,'verified_for_issue'=>false]),'created_at'=>now()]);
  },3);
  return redirect()->route('ra.trade.finance.issuers')->with('message','Issuer details saved as UNVERIFIED. Issuing invoices and VAT calculations remain disabled.');
 }
}
