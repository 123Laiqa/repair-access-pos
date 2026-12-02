<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
class RaPublicRepairRequestController extends Controller {
 // All booking requests are internal POS records. No public intake endpoint.
 private function context(Request $request): array {
  $u=$request->user();
  abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager','staff'],true),403);
  abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
  $branchIds=DB::table('ra_branches')->where('ra_shop_id',$u->ra_shop_id)->where('is_active',1)->pluck('id')->all();
  if ($u->ra_role!=='owner') {
   $branchIds=DB::table('ra_branch_user')->where('user_id',$u->id)->whereIn('ra_branch_id',$branchIds)->pluck('ra_branch_id')->all();
  }
  return [(int)$u->ra_shop_id,array_map('intval',$branchIds)];
 }
 public function create(Request $request) {
  [$shop,$branches]=$this->context($request);
  $shops=DB::table('ra_branches as b')->join('ra_shops as s','s.id','=','b.ra_shop_id')
   ->where('b.ra_shop_id',$shop)->whereIn('b.id',$branches)->where('b.is_active',1)
   ->where('s.status','approved')->select('s.id as shop_id','s.name as shop_name','b.id as branch_id','b.name as branch_name','b.city','b.postcode')
   ->orderBy('b.name')->get();
  return view('ra.operations.public_repair_request',compact('shops'));
 }
 public function store(Request $request) {
  [$shop,$branches]=$this->context($request);
  $data=$request->validate([
   'branch_id'=>['required','integer'],'customer_name'=>['required','string','max:160'],
   'customer_phone'=>['required','string','max:40'],'customer_email'=>['nullable','email','max:200'],
   'device_brand'=>['required','string','max:100'],'device_model'=>['required','string','max:130'],
   'issue'=>['required','string','min:10','max:3000']
  ]);
  $branch=DB::table('ra_branches')->where('id',$data['branch_id'])->where('ra_shop_id',$shop)
   ->whereIn('id',$branches)->where('is_active',1)->first();
  if (!$branch) return back()->withErrors(['branch_id'=>'Branch is not permitted.'])->withInput();
  $reference='POS-'.strtoupper(Str::random(12));
  DB::table('ra_public_repair_requests')->insert([
   'ra_shop_id'=>$shop,'ra_branch_id'=>$branch->id,'reference'=>$reference,
   'customer_name'=>$data['customer_name'],'customer_phone'=>$data['customer_phone'],
   'customer_email'=>$data['customer_email']??null,'device_brand'=>$data['device_brand'],
   'device_model'=>$data['device_model'],'issue'=>$data['issue'],'status'=>'pending',
   'created_at'=>now(),'updated_at'=>now()
  ]);
  return redirect()->route('ra.pos_repair_requests.create')->with('booking_reference',$reference);
 }
 public function index(Request $request){[$shop,$branches]=$this->context($request);$requests=DB::table('ra_public_repair_requests as r')->join('ra_branches as b','b.id','=','r.ra_branch_id')->where('r.ra_shop_id',$shop)->whereIn('r.ra_branch_id',$branches)->select('r.*','b.name as branch_name')->orderByDesc('r.id')->paginate(30);return view('ra.operations.public_repair_inbox',compact('requests'));}
 public function review(Request $request,$id){[$shop,$branches]=$this->context($request);$d=$request->validate(['decision'=>['required',Rule::in(['accepted','declined'])],'staff_notes'=>['required','string','max:2000']]);$changed=DB::transaction(function()use($id,$shop,$branches,$d,$request){$entry=DB::table('ra_public_repair_requests')->where('id',$id)->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$branches)->lockForUpdate()->first();abort_unless($entry,404);if($entry->status!=='pending')return false;DB::table('ra_public_repair_requests')->where('id',$id)->update(['status'=>$d['decision'],'staff_notes'=>$d['staff_notes'],'reviewed_by'=>$request->user()->id,'reviewed_at'=>now(),'updated_at'=>now()]);return true;});return back()->with('status',$changed?'Request reviewed. No repair ticket or payment created.':'Already reviewed; no changes made.');}
}
