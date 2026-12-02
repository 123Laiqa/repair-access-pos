<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\RaShop;
class RaBranchTaxController extends Controller {
 private function context(Request $request) {
  $u=$request->user();
  abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && $u->ra_role==='owner',403);
  abort_unless(RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);
  return (int)$u->ra_shop_id;
 }
 public function index(Request $request) {
  $shop=$this->context($request);
  $branches=DB::table('ra_branches')->where('ra_shop_id',$shop)->whereNull('deleted_at')->orderBy('name')->get(['id','name']);
  $selected=(int)$request->query('branch',($branches->first()->id??0));
  abort_unless($branches->contains('id',$selected) || !$selected,403);
  $settings=$selected ? DB::table('ra_branch_tax_settings')->where('ra_shop_id',$shop)->where('ra_branch_id',$selected)->first():null;
  return view('ra.operations.branch_tax_settings',compact('branches','selected','settings'));
 }
 public function save(Request $request) {
  $shop=$this->context($request);
  $data=$request->validate([
   'ra_branch_id'=>'required|integer',
   'vat_registration_status'=>'required|in:pending_review,unregistered,registered',
   'vat_number'=>'nullable|string|max:32|regex:/^[A-Za-z0-9 ]+$/',
   'default_vat_rate'=>'required|in:0,5,20',
   'tax_treatment'=>'required|in:standard,margin_preparation,not_registered,pending_review',
   'notes'=>'nullable|string|max:1000'
  ]);
  $branch=(int)$data['ra_branch_id'];
  abort_unless(DB::table('ra_branches')->where('ra_shop_id',$shop)->where('id',$branch)->whereNull('deleted_at')->exists(),403);
  if($data['tax_treatment']==='margin_preparation' && $data['vat_registration_status']!=='registered') return back()->withErrors(['tax_treatment'=>'Margin preparation requires registered status.'])->withInput();
  if($data['tax_treatment']==='not_registered' && $data['vat_registration_status']!=='unregistered') return back()->withErrors(['tax_treatment'=>'Not registered treatment requires unregistered status.'])->withInput();
  if($data['tax_treatment']==='standard' && $data['vat_registration_status']!=='registered') return back()->withErrors(['tax_treatment'=>'Standard VAT treatment requires registered status.'])->withInput();
  DB::transaction(function()use($shop,$branch,$data,$request){
   DB::table('ra_branch_tax_settings')->updateOrInsert(['ra_shop_id'=>$shop,'ra_branch_id'=>$branch],[
    'vat_registration_status'=>$data['vat_registration_status'],'vat_number'=>trim($data['vat_number']??'')?:null,
    'default_vat_rate'=>(int)$data['default_vat_rate'],'tax_treatment'=>$data['tax_treatment'],
    'notes'=>$data['notes']??null,'updated_at'=>now()]);
   DB::table('ra_audit_logs')->insert(['ra_shop_id'=>$shop,'actor_id'=>$request->user()->id,'action'=>'tax.branch_settings.updated','details'=>json_encode(['branch_id'=>$branch,'treatment'=>$data['tax_treatment']]),'created_at'=>now(),'updated_at'=>now()]);
  });
  return redirect()->route('ra.tax.branch.index',['branch'=>$branch])->with('message','Branch VAT settings saved. New Retail sales use these settings with the shop settings; existing issued document snapshots are unchanged.');
 }
}
