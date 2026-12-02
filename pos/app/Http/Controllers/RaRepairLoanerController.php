<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
class RaRepairLoanerController extends Controller {
 private function scoped(Request $r,int $id):array {
  $u=$r->user();abort_unless($u&&$u->ra_shop_id&&$u->ra_status==='active'&&!$u->trashed()&&in_array($u->ra_role,['owner','manager'],true),403);
  $shop=(int)$u->ra_shop_id;abort_unless(DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists(),403);
  $b=DB::table('ra_branches')->where('ra_shop_id',$shop)->where('is_active',1);
  if($u->ra_role==='manager')$b->whereIn('id',DB::table('ra_branch_user')->where('ra_shop_id',$shop)->where('user_id',$u->id)->select('ra_branch_id'));
  $rep=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$b->pluck('id'))->first();abort_unless($rep,404);
  abort_unless(DB::table('ra_customers')->where('id',$rep->ra_customer_id)->where('ra_shop_id',$shop)->exists(),404);
  return [$u,$shop,$rep];
 }
 public function index(Request $r,int $id){[$u,$shop,$repair]=$this->scoped($r,$id);$ready=Schema::hasTable('ra_repair_loaner_checkouts');
  $entries=$ready?DB::table('ra_repair_loaner_checkouts')->where('ra_shop_id',$shop)->where('ra_branch_id',$repair->ra_branch_id)->where('ra_repair_id',$id)->orderByDesc('id')->limit(100)->get():collect();
  return view('ra.operations.w104_repair_loaner',compact('u','repair','ready','entries'));
 }
 public function checkout(Request $r,int $id){[$u,$shop,$repair]=$this->scoped($r,$id);abort_unless(Schema::hasTable('ra_repair_loaner_checkouts'),409);
  $d=$r->validate(['asset_tag'=>'required|string|min:2|max:100','device_description'=>'required|string|min:5|max:240','checkout_condition'=>'required|string|min:12|max:1500','agreement_reference'=>'required|string|min:3|max:160','due_date'=>'required|date|after_or_equal:today','attested'=>'accepted']);
  $asset=strtoupper(trim($d['asset_tag']));$d['device_description']=trim($d['device_description']);
  DB::transaction(function()use($u,$shop,$repair,$id,$d,$asset){
   DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first();
   // W105: real registered, branch-matched, available loaner required before any issue.
   abort_unless(Schema::hasTable('ra_loaner_assets'),409,'Loaner asset registry migration pending');
   $registered=DB::table('ra_loaner_assets')->where('ra_shop_id',$shop)->where('ra_branch_id',$repair->ra_branch_id)->where('asset_tag',$asset)->lockForUpdate()->first();
   if(!$registered || $registered->status!=='available')throw ValidationException::withMessages(['asset_tag'=>'Loaner asset must be registered, available and assigned to this branch.']);
   if(DB::table('ra_repair_loaner_checkouts')->where('ra_shop_id',$shop)->where('asset_tag',$asset)->where('active_slot',1)->exists())throw ValidationException::withMessages(['asset_tag'=>'This loaner asset is already checked out and has not been returned.']);
   if(DB::table('ra_repair_loaner_checkouts')->where('ra_shop_id',$shop)->where('ra_repair_id',$id)->where('active_slot',1)->exists())throw ValidationException::withMessages(['asset_tag'=>'This repair already has an active loaner. Return it first.']);
   DB::table('ra_repair_loaner_checkouts')->insert(['ra_shop_id'=>$shop,'ra_branch_id'=>$repair->ra_branch_id,'ra_repair_id'=>$id,'ra_customer_id'=>$repair->ra_customer_id,'issued_by'=>$u->id,'asset_tag'=>$asset,'device_description'=>$d['device_description'],'checkout_condition'=>trim($d['checkout_condition']),'agreement_reference'=>trim($d['agreement_reference']),'due_date'=>$d['due_date'],'checked_out_at'=>now(),'status'=>'out','active_slot'=>1,'created_at'=>now(),'updated_at'=>now()]);
  });return redirect()->route('ra.w104.loaner.index',$id)->with('message','Loaner checkout recorded. This does not release the repaired device.');
 }
 public function markReturned(Request $r,int $id,int $loan){[$u,$shop,$repair]=$this->scoped($r,$id);abort_unless(Schema::hasTable('ra_repair_loaner_checkouts'),409);
  $d=$r->validate(['return_condition'=>'required|string|min:12|max:1500','return_reference'=>'required|string|min:3|max:160','returned_attested'=>'accepted']);
  DB::transaction(function()use($u,$shop,$repair,$id,$loan,$d){
   $row=DB::table('ra_repair_loaner_checkouts')->where('id',$loan)->where('ra_shop_id',$shop)->where('ra_branch_id',$repair->ra_branch_id)->where('ra_repair_id',$id)->lockForUpdate()->first();abort_unless($row,404);
   abort_unless($row->status==='out'&&(int)$row->active_slot===1,409,'Loaner already returned');
   DB::table('ra_repair_loaner_checkouts')->where('id',$loan)->where('status','out')->update(['status'=>'returned','active_slot'=>null,'returned_by'=>$u->id,'return_condition'=>trim($d['return_condition']),'return_reference'=>trim($d['return_reference']),'returned_at'=>now(),'updated_at'=>now()]);
  });return redirect()->route('ra.w104.loaner.index',$id)->with('message','Loaner return recorded.');
 }
}
