<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
class RaCorporateBillingApprovalController extends Controller {
 private function shop(Request $r):int { $u=$r->user(); abort_unless($u && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager'],true) && $u->ra_shop_id,403); abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403); abort_unless(Schema::hasTable('ra_corporate_billing_decisions'),503); return (int)$u->ra_shop_id; }
 private function fetch(int $shop,int $batch):array { $b=DB::table('ra_corporate_batches')->where('shop_id',$shop)->where('id',$batch)->first(); abort_unless($b,404); $d=DB::table('ra_corporate_billing_drafts')->where('shop_id',$shop)->where('batch_id',$batch)->first(); abort_unless($d,404); return [$b,$d]; }
 public function show(Request $r,int $id) { $shop=$this->shop($r); [$batch,$draft]=$this->fetch($shop,$id); $decisions=DB::table('ra_corporate_billing_decisions')->where('shop_id',$shop)->where('draft_id',$draft->id)->orderByDesc('id')->get(); return view('ra.corporate.billing_review',compact('batch','draft','decisions')); }
 public function decide(Request $r,int $id) { $shop=$this->shop($r); $input=$r->validate(['decision'=>'required|in:approved,rejected','reason'=>'required|string|min:5|max:2000']); DB::transaction(function()use($shop,$r,$id,$input){
    $batch=DB::table('ra_corporate_batches')->where('shop_id',$shop)->where('id',$id)->lockForUpdate()->first(); abort_unless($batch,404);
    $draft=DB::table('ra_corporate_billing_drafts')->where('shop_id',$shop)->where('batch_id',$id)->lockForUpdate()->first(); abort_unless($draft,404);
    abort_unless($draft->status==='draft',422,'Only pending drafts can be reviewed');
    abort_if((int)$draft->created_by === (int)$r->user()->id,422,'The draft creator cannot approve or reject their own draft');
    $hasDecision=DB::table('ra_corporate_billing_decisions')->where('shop_id',$shop)->where('draft_id',$draft->id)->exists(); abort_if($hasDecision,422,'Draft already has a decision');
    DB::table('ra_corporate_billing_decisions')->insert(['shop_id'=>$shop,'batch_id'=>$id,'draft_id'=>$draft->id,'decision'=>$input['decision'],'reason'=>$input['reason'],'actor_id'=>$r->user()->id,'decided_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
    $affected=DB::table('ra_corporate_billing_drafts')->where('id',$draft->id)->where('shop_id',$shop)->where('status','draft')->update(['status'=>$input['decision'],'updated_at'=>now()]); abort_unless($affected===1,409,'Draft status changed during review');
    DB::table('ra_corporate_events')->insert(['batch_id'=>$id,'device_id'=>null,'actor_id'=>$r->user()->id,'kind'=>'billing_'.$input['decision'],'note'=>substr($input['reason'],0,500),'created_at'=>now()]);
  }); return redirect()->route('ra.corporate.billing.review',$id)->with('message','Decision recorded. No invoice or financial posting created.'); }
}
