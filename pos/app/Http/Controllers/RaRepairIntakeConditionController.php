<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
class RaRepairIntakeConditionController extends Controller {
 private function scoped(Request $r,int $id): array {
  $u=$r->user();abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager'],true),403);
  $shop=(int)$u->ra_shop_id;abort_unless(DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists(),403);
  $q=DB::table('ra_branches')->where('ra_shop_id',$shop)->where('is_active',1);
  if($u->ra_role==='manager')$q->whereIn('id',DB::table('ra_branch_user')->where('ra_shop_id',$shop)->where('user_id',$u->id)->select('ra_branch_id'));
  $branches=$q->pluck('id')->all();
  $repair=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shop)->whereIn('ra_branch_id',$branches)->first();abort_unless($repair,404);
  abort_unless(DB::table('ra_customers')->where('id',$repair->ra_customer_id)->where('ra_shop_id',$shop)->exists(),404);
  return [$shop,$repair];
 }
 public function index(Request $r,int $id){[$shop,$repair]=$this->scoped($r,$id);$ready=Schema::hasTable('ra_repair_intake_conditions');$entries=$ready?DB::table('ra_repair_intake_conditions')->where('ra_shop_id',$shop)->where('ra_repair_id',$id)->orderByDesc('id')->limit(50)->get():collect();return view('ra.operations.w102_repair_intake_conditions',compact('repair','entries','ready'));}
 public function store(Request $r,int $id){[$shop,$repair]=$this->scoped($r,$id);abort_unless(Schema::hasTable('ra_repair_intake_conditions'),409,'W102 migration pending');
  $d=$r->validate(['screen_condition'=>'required|in:intact,cracked,scratched,not_checked','housing_condition'=>'required|in:intact,damaged,scratched,not_checked','power_status'=>'required|in:powers_on,does_not_power_on,not_checked','included_items'=>'required|string|max:500','condition_notes'=>'required|string|min:10|max:3000','ack_reference'=>'nullable|string|max:160','confirmed'=>'accepted']);
  $n=trim($d['condition_notes']);$acc=trim($d['included_items']);abort_if(!$n || !$acc,422,'Intake notes and accessories required');
  DB::transaction(function()use($r,$id,$shop,$repair,$d,$n,$acc){
   $locked=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$shop)->lockForUpdate()->first();abort_unless($locked && (int)$locked->ra_branch_id===(int)$repair->ra_branch_id && (int)$locked->ra_customer_id===(int)$repair->ra_customer_id,409);
   if(DB::table('ra_repair_intake_conditions')->where('ra_repair_id',$id)->exists())throw ValidationException::withMessages(['condition_notes'=>'An intake snapshot already exists. Original must be preserved; do not overwrite.']);
   DB::table('ra_repair_intake_conditions')->insert(['ra_shop_id'=>$shop,'ra_branch_id'=>$repair->ra_branch_id,'ra_repair_id'=>$id,'ra_customer_id'=>$repair->ra_customer_id,'recorded_by'=>$r->user()->id,'screen_condition'=>$d['screen_condition'],'housing_condition'=>$d['housing_condition'],'power_status'=>$d['power_status'],'included_items'=>$acc,'condition_notes'=>$n,'ack_reference'=>trim((string)($d['ack_reference']??''))?:null,'created_at'=>now(),'updated_at'=>now()]);
  });
  return redirect()->route('ra.w102.intake.index',$id)->with('message','Repair intake evidence recorded; original preserved.');
 }
}
