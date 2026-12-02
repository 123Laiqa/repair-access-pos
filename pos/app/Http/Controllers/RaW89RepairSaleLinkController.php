<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
class RaW89RepairSaleLinkController extends Controller {
 private function scoped(Request $request,int $id): object {
  $u=$request->user();abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed(),403);
  abort_unless(in_array($u->ra_role,['owner','manager'],true),403);
  abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
  $r=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$u->ra_shop_id)->first();abort_unless($r,404);
  abort_unless(DB::table('ra_branches')->where('id',$r->ra_branch_id)->where('ra_shop_id',$u->ra_shop_id)->where('is_active',1)->exists(),403);
  if($u->ra_role!=='owner')abort_unless(DB::table('ra_branch_user')->where('ra_shop_id',$u->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('user_id',$u->id)->exists(),403);
  return $r;
 }
 public function show(Request $request,int $id) {
  $repair=$this->scoped($request,$id);
  $ready=Schema::hasTable('ra_repair_sale_links');
  $link=$ready? DB::table('ra_repair_sale_links')->where('ra_shop_id',$repair->ra_shop_id)->where('ra_repair_id',$id)->first():null;
  $sale=$link?DB::table('ra_sales')->where('id',$link->ra_sale_id)->where('ra_shop_id',$repair->ra_shop_id)->first():null;
  return view('ra.operations.w89_repair_sale_link',compact('repair','ready','link','sale'));
 }
 public function store(Request $request,int $id) {
  $repair=$this->scoped($request,$id);
  abort_unless(Schema::hasTable('ra_repair_sale_links'),503,'W89 migration pending');
  $data=$request->validate(['sale_id'=>['required','integer','min:1'],'evidence_reference'=>['required','string','min:5','max:160'],'reason'=>['required','string','min:20','max:2000'],'attest'=>['accepted']]);
  $uid=$request->user()->id;
  DB::transaction(function() use($repair,$data,$uid) {
   // A repair row lock serializes mapping requests for this ticket.
   $locked=DB::table('ra_repairs')->where('id',$repair->id)->where('ra_shop_id',$repair->ra_shop_id)->lockForUpdate()->first();
   abort_unless($locked,404);
   if(DB::table('ra_repair_sale_links')->where('ra_repair_id',$repair->id)->exists())throw ValidationException::withMessages(['sale_id'=>'Repair already has a recorded sale link. No second allocation allowed.']);
   $sale=DB::table('ra_sales')->where('id',(int)$data['sale_id'])->where('ra_shop_id',$repair->ra_shop_id)->lockForUpdate()->first();
   if(!$sale || (int)$sale->ra_branch_id!==(int)$repair->ra_branch_id || (int)$sale->ra_customer_id!==(int)$repair->ra_customer_id)throw ValidationException::withMessages(['sale_id'=>'Sale must belong to this exact shop, branch and customer.']);
   if($sale->status!=='completed' || (int)$sale->total_pence<=0)throw ValidationException::withMessages(['sale_id'=>'Only positive completed sales can be reviewed.']);
   if(DB::table('ra_repair_sale_links')->where('ra_sale_id',$sale->id)->exists())throw ValidationException::withMessages(['sale_id'=>'This sale is already mapped to another repair.']);
   // Refuse any sale already touched by returns/refunds/voids; no false clearance.
   foreach(['ra_sale_returns','ra_sale_refunds','ra_sale_voids'] as $table){
    if(!Schema::hasTable($table))throw ValidationException::withMessages(['sale_id'=>'Financial exception tables must be available.']);
    if(DB::table($table)->where('ra_shop_id',$repair->ra_shop_id)->where('ra_sale_id',$sale->id)->exists())throw ValidationException::withMessages(['sale_id'=>'Sale has a return/refund/VOID record; review separately before any allocation.']);
   }
   DB::table('ra_repair_sale_links')->insert([
    'ra_shop_id'=>$repair->ra_shop_id,'ra_branch_id'=>$repair->ra_branch_id,'ra_repair_id'=>$repair->id,'ra_sale_id'=>$sale->id,'linked_by'=>$uid,
    'evidence_reference'=>trim($data['evidence_reference']),'reason'=>trim($data['reason']),
    'created_at'=>now(),'updated_at'=>now()
   ]);
  },3);
  return redirect()->route('ra.w89.repair_sale_link.show',$repair->id)->with('success','Evidence mapping recorded. Payment is NOT verified; customer handover remains LOCKED.');
 }
}
