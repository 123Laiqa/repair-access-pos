<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
class RaRepairWorkbenchController extends Controller {
 private function scope(Request $r): array {
  $u=$r->user();abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager','cashier','technician'],true),403);
  abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
  $q=DB::table('ra_branches')->where('ra_shop_id',$u->ra_shop_id)->where('is_active',1);
  if($u->ra_role!=='owner')$q->whereIn('id',DB::table('ra_branch_user')->where('ra_shop_id',$u->ra_shop_id)->where('user_id',$u->id)->select('ra_branch_id'));
  return [(int)$u->ra_shop_id,$q->pluck('id')->map(fn($n)=>(int)$n)->all()];
 }
 private function repair(Request $r,int $id): object {
  [$shop,$branches]=$this->scope($r);
  $q=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$branches);
  if($r->user()->ra_role==='technician')$q->where('assigned_to',$r->user()->id);
  $t=$q->first();abort_unless($t,404);return $t;
 }
 public function board(Request $r){
  [$shop,$branches]=$this->scope($r);$u=$r->user();
  $branch=$r->query('branch');$chosen=filter_var($branch,FILTER_VALIDATE_INT);
  if($branch!==null && $branch!=='' )abort_unless($chosen && in_array($chosen,$branches,true),403);
  $q=DB::table('ra_repairs as rr')->leftJoin('users as u','u.id','=','rr.assigned_to')->leftJoin('ra_branches as b','b.id','=','rr.ra_branch_id')
  ->where('rr.ra_shop_id',$shop)->whereIn('rr.ra_branch_id',$branches)->whereNotIn('rr.status',['completed','collected','cancelled']);
  if($chosen)$q->where('rr.ra_branch_id',$chosen);
  if($u->ra_role==='technician')$q->where('rr.assigned_to',$u->id);
  $tickets=$q->select('rr.id','rr.device_brand','rr.device_model','rr.fault','rr.status','rr.due_date','rr.assigned_to','rr.ra_branch_id','u.name as technician','b.name as branch_name')->orderBy('rr.due_date')->orderBy('rr.id')->limit(250)->get();
  $counts=$tickets->groupBy(fn($t)=>$t->assigned_to ? ('tech-'.$t->assigned_to) : 'unassigned')->map(fn($items)=>$items->count());
  $allBranches=DB::table('ra_branches')->where('ra_shop_id',$shop)->whereIn('id',$branches)->orderBy('name')->get();
  return view('ra.operations.repair_workbench',compact('tickets','counts','allBranches','chosen'));
 }
 public function diagnostics(Request $r,int $id){
  $ticket=$this->repair($r,$id);
  $entries=DB::table('ra_repair_diagnostics as d')->leftJoin('users as u','u.id','=','d.created_by')->where('d.ra_repair_id',$id)->where('d.ra_shop_id',$ticket->ra_shop_id)->orderByDesc('d.id')->select('d.*','u.name as author')->limit(100)->get();
  return view('ra.operations.repair_diagnostics',compact('ticket','entries'));
 }
 public function save(Request $r,int $id){
  $ticket=$this->repair($r,$id);
  abort_if(in_array($ticket->status,['completed','collected','cancelled'],true),422,'Closed repairs cannot accept new diagnostics.');
  $d=$r->validate(['diagnosis'=>'required|string|max:3000','condition'=>'required|in:pass,fail,not_tested','power'=>'nullable|boolean','display'=>'nullable|boolean','battery'=>'nullable|boolean','charging'=>'nullable|boolean','network'=>'nullable|boolean','camera'=>'nullable|boolean','data_warning'=>'nullable|boolean']);
  $check=[];foreach(['power','display','battery','charging','network','camera','data_warning'] as $k)$check[$k]=$r->boolean($k);
  DB::transaction(function()use($ticket,$r,$id,$d,$check){
   $t=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$ticket->ra_shop_id)->where('ra_branch_id',$ticket->ra_branch_id)->lockForUpdate()->first();
   abort_unless($t && !in_array($t->status,['completed','collected','cancelled'],true),409);
   DB::table('ra_repair_diagnostics')->insert(['ra_shop_id'=>$t->ra_shop_id,'ra_branch_id'=>$t->ra_branch_id,'ra_repair_id'=>$id,'created_by'=>$r->user()->id,'condition'=>$d['condition'],'diagnosis'=>$d['diagnosis'],'checklist'=>json_encode($check),'created_at'=>now(),'updated_at'=>now()]);
   DB::table('ra_repair_events')->insert(['ra_repair_id'=>$id,'user_id'=>$r->user()->id,'old_status'=>$t->status,'new_status'=>$t->status,'note'=>'Diagnostic checklist recorded ('.$d['condition'].').','created_at'=>now(),'updated_at'=>now()]);
  });
  return redirect()->route('ra.repair_diag.show',$id)->with('message','Diagnostic entry saved. Repair status unchanged.');
 }
}
