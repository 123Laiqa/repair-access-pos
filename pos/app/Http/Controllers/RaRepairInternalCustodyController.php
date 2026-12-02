<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
class RaRepairInternalCustodyController extends Controller {
 private function permittedBranchIds($u,int $shop):array {
  $q=DB::table('ra_branches')->where('ra_shop_id',$shop)->where('is_active',1);
  if($u->ra_role==='manager')$q->whereIn('id',DB::table('ra_branch_user')->where('ra_shop_id',$shop)->where('user_id',$u->id)->select('ra_branch_id'));
  return array_map('intval',$q->pluck('id')->all());
 }
 private function scoped(Request $req,int $id):array {
  $u=$req->user();abort_unless($u&&$u->ra_shop_id&&$u->ra_status==='active'&&!$u->trashed()&&in_array($u->ra_role,['owner','manager'],true),403);
  $shop=(int)$u->ra_shop_id;abort_unless(DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists(),403);
  $repair=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$this->permittedBranchIds($u,$shop))->first();abort_unless($repair,404);
  return [$u,$shop,$repair];
 }
 private function targetAllowed(int $id,int $shop,int $branch):bool {
  $q=DB::table('users')->where('id',$id)->where('ra_shop_id',$shop)->where('ra_status','active')->whereNull('deleted_at')->whereIn('ra_role',['owner','manager']);
  $q->where(function($sub)use($shop,$branch){$sub->where('ra_role','owner')->orWhere(function($mgr)use($shop,$branch){$mgr->where('ra_role','manager')->whereExists(function($sq)use($shop,$branch){$sq->selectRaw('1')->from('ra_branch_user')->whereColumn('ra_branch_user.user_id','users.id')->where('ra_branch_user.ra_shop_id',$shop)->where('ra_branch_user.ra_branch_id',$branch);});});});
  return $q->exists();
 }
 public function index(Request $req,int $id){[$u,$shop,$repair]=$this->scoped($req,$id);$ready=Schema::hasTable('ra_repair_internal_custody');
  $entries=$ready?DB::table('ra_repair_internal_custody as c')->leftJoin('users as giver','giver.id','=','c.requested_by')->leftJoin('users as receiver','receiver.id','=','c.recipient_user_id')->where('c.ra_shop_id',$shop)->where('c.ra_repair_id',$id)->select('c.*','giver.name as giver_name','receiver.name as receiver_name')->orderByDesc('c.id')->limit(100)->get():collect();
  $users=DB::table('users')->where('ra_shop_id',$shop)->where('ra_status','active')->whereNull('deleted_at')->whereIn('ra_role',['owner','manager'])->orderBy('name')->get(['id','name','ra_role'])->filter(fn($person)=> (int)$person->id!==(int)$u->id && $this->targetAllowed((int)$person->id,$shop,(int)$repair->ra_branch_id));
  return view('ra.operations.w103_repair_internal_custody',compact('repair','ready','entries','users','u'));
 }
 public function requestTransfer(Request $req,int $id){[$u,$shop,$repair]=$this->scoped($req,$id);abort_unless(Schema::hasTable('ra_repair_internal_custody'),409,'W103 migration pending');
  $d=$req->validate(['recipient_user_id'=>'required|integer|min:1','handoff_reference'=>'required|string|min:3|max:160','handoff_note'=>'required|string|min:12|max:2000','confirmed'=>'accepted']);
  $target=(int)$d['recipient_user_id'];abort_if($target===(int)$u->id,422,'Two different users required');abort_unless($this->targetAllowed($target,$shop,(int)$repair->ra_branch_id),422,'Recipient is not authorized for this branch');
  DB::transaction(function()use($u,$shop,$repair,$id,$d,$target){
   DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shop)->lockForUpdate()->first();
   $latest=DB::table('ra_repair_internal_custody')->where('ra_repair_id',$id)->orderByDesc('id')->first();
   if($latest&&$latest->status==='pending')throw ValidationException::withMessages(['recipient_user_id'=>'A pending internal handoff must be accepted or rejected first.']);
   if($latest&&$latest->status==='accepted'&&(int)$latest->recipient_user_id!==(int)$u->id)throw ValidationException::withMessages(['recipient_user_id'=>'Only the last confirmed recipient may initiate a subsequent handoff.']);
   if($latest&&$latest->status==='rejected'&&(int)$latest->requested_by!==(int)$u->id)throw ValidationException::withMessages(['recipient_user_id'=>'After rejection only the originating custodian can retry.']);
   DB::table('ra_repair_internal_custody')->insert(['ra_shop_id'=>$shop,'ra_branch_id'=>$repair->ra_branch_id,'ra_repair_id'=>$id,'requested_by'=>$u->id,'recipient_user_id'=>$target,'handoff_reference'=>trim($d['handoff_reference']),'handoff_note'=>trim($d['handoff_note']),'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
  });
  return redirect()->route('ra.w103.custody.index',$id)->with('message','Internal handoff requested; recipient must independently confirm receipt.');
 }
 public function decide(Request $req,int $id,int $entry){[$u,$shop,$repair]=$this->scoped($req,$id);abort_unless(Schema::hasTable('ra_repair_internal_custody'),409);
  $d=$req->validate(['decision'=>'required|in:accepted,rejected','decision_note'=>'required|string|min:8|max:1000']);
  DB::transaction(function()use($req,$u,$shop,$repair,$id,$entry,$d){
   DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shop)->lockForUpdate()->first();
   $row=DB::table('ra_repair_internal_custody')->where('id',$entry)->where('ra_repair_id',$id)->where('ra_shop_id',$shop)->where('ra_branch_id',$repair->ra_branch_id)->lockForUpdate()->first();abort_unless($row,404);
   abort_unless($row->status==='pending',409,'Handoff already reviewed');abort_unless((int)$row->recipient_user_id===(int)$u->id&&(int)$row->requested_by!==(int)$u->id,403);
   abort_unless($this->targetAllowed((int)$u->id,$shop,(int)$repair->ra_branch_id),403);
   DB::table('ra_repair_internal_custody')->where('id',$entry)->where('status','pending')->update(['status'=>$d['decision'],'decision_note'=>trim($d['decision_note']),'decided_at'=>now(),'updated_at'=>now()]);
  });return redirect()->route('ra.w103.custody.index',$id)->with('message','Internal handoff decision recorded.');
 }
}
