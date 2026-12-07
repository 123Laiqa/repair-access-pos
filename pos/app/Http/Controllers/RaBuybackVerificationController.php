<?php
namespace App\Http\Controllers;
use App\Models\RaBranch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class RaBuybackVerificationController extends Controller {
 public function index(Request $request) {
  $user=$request->user();
  abort_unless($user && $user->ra_status==='active' && !$user->trashed() && $user->ra_role==='owner' && $user->ra_shop_id,403);
  $rows=DB::table('ra_buyback_release_evidence as e')
   ->join('ra_catalog_buy_intakes as b','b.id','=','e.ra_catalog_buy_intake_id')
   ->where('e.ra_shop_id',$user->ra_shop_id)->where('e.status','pending')
   ->whereIn('e.ra_branch_id',RaBranch::availableTo($user)->select('id'))
   ->select('e.*','b.imei_serial','b.acquisition_pence','b.payment_method')
   ->orderBy('e.id')->limit(100)->get();
  return view('ra.catalog.buyback_review',compact('rows'));
 }
 public function release(Request $request,int $id) {
  $user=$request->user();
  abort_unless($user && $user->ra_status==='active' && !$user->trashed() && $user->ra_role==='owner' && $user->ra_shop_id,403);
  abort_unless(DB::table('ra_shops')->where('id',$user->ra_shop_id)->where('status','approved')->exists(),403);
  abort_unless(config('ra_buyback.hold_until_verified',false),423,'Buyback release flow is not enabled.');
  $data=$request->validate([
   'payout_evidence_reference'=>'required|string|min:5|max:160',
   'payout_review_note'=>'required|string|min:10|max:500',
   'seller_ownership_verified'=>'accepted',
   'payout_evidence_verified'=>'accepted',
  ]);
  DB::transaction(function()use($user,$id,$data){
   $ev=DB::table('ra_buyback_release_evidence')->where('ra_catalog_buy_intake_id',$id)->where('ra_shop_id',$user->ra_shop_id)->lockForUpdate()->first();
   abort_unless($ev,404);
   abort_unless(RaBranch::availableTo($user)->whereKey($ev->ra_branch_id)->exists(),403);
   abort_unless((int)$ev->intake_actor_id !== (int)$user->id,403,'Intake recorder cannot approve their own buyback.');
   abort_unless($ev->status==='pending',409,'Buyback already reviewed.');
   abort_unless($ev->seller_ownership_declared && strlen((string)$ev->seller_declaration_reference)>=5,422,'Seller declaration missing.');
   $intake=DB::table('ra_catalog_buy_intakes')->where('id',$id)->where('ra_shop_id',$ev->ra_shop_id)->where('ra_branch_id',$ev->ra_branch_id)->lockForUpdate()->first();
   abort_unless($intake && $intake->status==='pending_verification' && (int)$intake->serial_unit_id===(int)$ev->ra_serial_unit_id,409);
   $unit=DB::table('ra_serial_units')->where('id',$ev->ra_serial_unit_id)->where('ra_shop_id',$ev->ra_shop_id)->where('ra_branch_id',$ev->ra_branch_id)->lockForUpdate()->first();
   abort_unless($unit && $unit->status==='pending_verification' && (int)$unit->ra_product_id===(int)$intake->product_id,409);
   $stockKey=['ra_shop_id'=>$ev->ra_shop_id,'ra_branch_id'=>$ev->ra_branch_id,'ra_product_id'=>$intake->product_id];
   DB::table('ra_stocks')->insertOrIgnore($stockKey+['quantity'=>0,'created_at'=>now(),'updated_at'=>now()]);
   DB::table('ra_stocks')->where($stockKey)->increment('quantity',1,['updated_at'=>now()]);
   DB::table('ra_stock_movements')->insert($stockKey+['user_id'=>$user->id,'quantity_change'=>1,'reason'=>'purchase','serial'=>$unit->serial,'created_at'=>now(),'updated_at'=>now()]);
   DB::table('ra_serial_units')->where('id',$unit->id)->update(['status'=>'in_stock','updated_at'=>now()]);
   DB::table('ra_catalog_buy_intakes')->where('id',$id)->update(['status'=>'recorded','updated_at'=>now()]);
   DB::table('ra_buyback_release_evidence')->where('id',$ev->id)->update(['status'=>'released','payout_evidence_reference'=>$data['payout_evidence_reference'],'payout_review_note'=>$data['payout_review_note'],'reviewed_by'=>$user->id,'reviewed_at'=>now(),'updated_at'=>now()]);
  },3);
  return redirect()->route('ra.catalog.index',['tab'=>'intakes'])->with('message','Buyback reviewed and released into saleable stock.');
 }
}
