<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
class RaWarrantyClaimController extends Controller {
 private function access(Request $request,int $id) {
  $u=$request->user();abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager','technician'],true),403);
  $repair=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$u->ra_shop_id)->first();abort_unless($repair,404);
  if($u->ra_role!=='owner')abort_unless(DB::table('ra_branch_user')->where('ra_branch_id',$repair->ra_branch_id)->where('user_id',$u->id)->exists(),403);
  return $repair;
 }
 public function show(Request $request,$id){$repair=$this->access($request,(int)$id);$claims=DB::table('ra_repair_warranty_claims')->where('ra_repair_id',$repair->id)->where('ra_shop_id',$repair->ra_shop_id)->orderByDesc('id')->get();return view('ra.operations.repair_warranty_claims',compact('repair','claims'));}
 public function store(Request $request,$id){$repair=$this->access($request,(int)$id);abort_unless(in_array($repair->status,['completed','collected'],true),422,'Only completed or collected repairs can have warranty claims.');$d=$request->validate(['issue'=>'required|string|min:10|max:3000']);DB::table('ra_repair_warranty_claims')->insert(['ra_shop_id'=>$repair->ra_shop_id,'ra_branch_id'=>$repair->ra_branch_id,'ra_repair_id'=>$repair->id,'reference'=>'WC-'.strtoupper(Str::random(12)),'issue'=>$d['issue'],'status'=>'submitted','created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);return back()->with('status','Warranty claim recorded. No payment, stock or repair status changed.');}
 public function review(Request $request,$id,$claim){$repair=$this->access($request,(int)$id);abort_unless(in_array($request->user()->ra_role,['owner','manager'],true),403);$d=$request->validate(['status'=>['required',Rule::in(['under_review','approved','declined','resolved'])],'staff_notes'=>'required|string|max:2000']);DB::transaction(function()use($repair,$claim,$d,$request){$c=DB::table('ra_repair_warranty_claims')->where('id',$claim)->where('ra_repair_id',$repair->id)->where('ra_shop_id',$repair->ra_shop_id)->lockForUpdate()->first();abort_unless($c,404);abort_if(in_array($c->status,['declined','resolved'],true),409,'Finalised claim cannot be changed.');DB::table('ra_repair_warranty_claims')->where('id',$claim)->update(['status'=>$d['status'],'staff_notes'=>$d['staff_notes'],'reviewed_by'=>$request->user()->id,'reviewed_at'=>now(),'updated_at'=>now()]);});return back()->with('status','Warranty review saved. No financial or stock records modified.');}
}
