<?php
namespace App\Http\Controllers;
use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/** W26: internal supplier applicant intake and human admin decision only. No marketplace publishing or payment entitlement. */
class RaWholesaleApplicationsController extends Controller {
 private function owner(Request $request): int {
  $u=$request->user();
  abort_unless($u && $u->ra_role==='owner' && $u->ra_status==='active' && !$u->trashed() && $u->ra_shop_id,403);
  abort_unless(RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);
  return (int)$u->ra_shop_id;
 }
 private function admin(Request $request): void {
  $u=$request->user();abort_unless($u && $u->ra_role==='super_admin' && $u->ra_status==='active' && !$u->trashed(),403);
 }
 private function ready(): void { abort_unless(Schema::hasTable('ra_wholesale_supplier_applications'),503,'Run W26 migration first'); }
 public function index(Request $request) {
  $shop=$this->owner($request);$this->ready();
  $application=DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$shop)->first();
  return view('ra.wholesale.apply',compact('application'));
 }
 public function submit(Request $request) {
  $shop=$this->owner($request);$this->ready();
  $data=$request->validate([
   'business_name'=>['required','string','max:180'],
   'business_registration'=>['nullable','string','max:90'],
   'contact_email'=>['required','email','max:180'],
   'phone'=>['nullable','string','max:60'],
   'products_offered'=>['required','string','max:800'],
  ]);
  $created=DB::transaction(function()use($shop,$request,$data){
   if (DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$shop)->lockForUpdate()->exists()) return false;
   try {
    DB::table('ra_wholesale_supplier_applications')->insert(array_merge($data,[
     'ra_shop_id'=>$shop,'submitted_by'=>$request->user()->id,'status'=>'pending',
     'created_at'=>now(),'updated_at'=>now(),
    ]));return true;
   } catch(\Illuminate\Database\UniqueConstraintViolationException $e){return false;}
  });
  if(!$created) return redirect()->route('ra.wholesale.application')->with('error','Application already exists. Contact support if an update is needed.');
  return redirect()->route('ra.wholesale.application')->with('success','Supplier application submitted for manual review. This does not enable selling or payouts.');
 }
 public function queue(Request $request) {
  $this->admin($request);$this->ready();
  $apps=DB::table('ra_wholesale_supplier_applications as a')->leftJoin('ra_shops as s','s.id','=','a.ra_shop_id')
   ->select('a.*','s.name as shop_name')->orderByRaw("CASE WHEN a.status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('a.created_at')->paginate(30);
  return view('ra.wholesale.admin',compact('apps'));
 }
 public function decide(Request $request,int $id) {
  $this->admin($request);$this->ready();
  $data=$request->validate(['decision'=>['required',Rule::in(['approved','rejected'])],'review_note'=>['required','string','max:1000']]);
  $updated=DB::table('ra_wholesale_supplier_applications')->where('id',$id)->where('status','pending')->update([
   'status'=>$data['decision'],'review_note'=>$data['review_note'],'reviewed_by'=>$request->user()->id,
   'reviewed_at'=>now(),'updated_at'=>now(),
  ]);
  if(!$updated) return back()->with('error','Application not found or already reviewed. No changes made.');
  return redirect()->route('ra.wholesale.admin')->with('success','Manual review recorded. No marketplace seller capability or payout was activated.');
 }
}
