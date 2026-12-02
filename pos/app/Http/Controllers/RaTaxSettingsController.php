<?php
namespace App\Http\Controllers;
use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class RaTaxSettingsController extends Controller {
 private function shop(Request $request): int {
  $u=$request->user();
  abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && $u->ra_role==='owner',403);
  abort_unless(RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);
  return (int)$u->ra_shop_id;
 }
 public function index(Request $request) {
  $shop=$this->shop($request);
  $settings=DB::table('ra_tax_settings')->where('ra_shop_id',$shop)->first();
  return view('ra.operations.tax_settings',compact('settings'));
 }
 public function save(Request $request) {
  $shop=$this->shop($request);
  $data=$request->validate([
   'vat_registration_status'=>'required|in:unregistered,registered,pending_review',
   'vat_number'=>'nullable|string|max:32|regex:/^[A-Za-z0-9 ]+$/',
   'default_vat_rate'=>'required|numeric|in:0,5,20',
   'margin_scheme_enabled'=>'nullable|boolean',
   'notes'=>'nullable|string|max:1000'
  ]);
  $enabled=$request->boolean('margin_scheme_enabled');
  if($enabled && $data['vat_registration_status']!=='registered')return back()->withErrors(['margin_scheme_enabled'=>'VAT registration must be marked registered before enabling margin-scheme preparation.'])->withInput();
  DB::transaction(function()use($shop,$data,$enabled,$request){
   DB::table('ra_tax_settings')->updateOrInsert(['ra_shop_id'=>$shop],[
    'vat_registration_status'=>$data['vat_registration_status'],
    'vat_number'=>trim($data['vat_number']??'') ?: null,
    'default_vat_rate'=>$data['default_vat_rate'],
    'margin_scheme_enabled'=>$enabled,
    'notes'=>$data['notes']??null,
    'updated_at'=>now()
   ]);
   DB::table('ra_audit_logs')->insert(['ra_shop_id'=>$shop,'actor_id'=>$request->user()->id,'action'=>'tax.settings.updated','details'=>json_encode(['registration_status'=>$data['vat_registration_status'],'default_rate'=>$data['default_vat_rate'],'margin_preparation'=>$enabled]),'created_at'=>now(),'updated_at'=>now()]);
  });
  return back()->with('message','VAT settings saved. New Retail sales use the shop and branch settings; existing issued document snapshots are unchanged.');
 }
}
