<?php
namespace App\Http\Controllers;
use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
/** Buyer feedback linked to supplier-reported Received enquiries; NOT verified commercial purchases. */
class RaWholesaleReviewController extends Controller {
 private function ready():void {abort_unless(Schema::hasTable('ra_wholesale_buyer_reviews')&&Schema::hasTable('ra_wholesale_handoffs')&&Schema::hasTable('ra_wholesale_order_requests'),503);}
 private function role(Request $r,string $role):int {
  $u=$r->user();abort_unless($u&&$u->ra_role===$role&&$u->ra_status==='active'&&!$u->trashed(),403);
  if($role==='super_admin')return 0;
  $shop=(int)$u->ra_shop_id;abort_unless($shop&&RaShop::whereKey($shop)->where('status','approved')->exists(),403);return $shop;
 }
 private function supplier(Request $r):int {
  $shop=$this->role($r,'owner');$this->ready();
  abort_unless(DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$shop)->where('status','approved')->exists(),403);return $shop;
 }
 public function buyerIndex(Request $r){
  $shop=$this->role($r,'owner');$this->ready();
  $orders=DB::table('ra_wholesale_order_requests as o')->join('ra_wholesale_handoffs as h','h.order_request_id','=','o.id')
   ->join('ra_wholesale_products as p','p.id','=','o.product_id')->join('ra_shops as s','s.id','=','o.supplier_shop_id')
   ->leftJoin('ra_wholesale_buyer_reviews as v','v.order_request_id','=','o.id')
   ->where('o.buyer_shop_id',$shop)->where('o.status','accepted')->where('h.status','received')->whereColumn('h.buyer_shop_id','o.buyer_shop_id')->whereColumn('h.supplier_shop_id','o.supplier_shop_id')
   ->select('o.id','p.name as product_name','p.sku','s.name as supplier_name','v.id as review_id','v.rating','v.feedback','v.status')->orderByDesc('o.id')->paginate(20);
  return view('ra.wholesale.w43-buyer',compact('orders'));
 }
 public function submit(Request $r,int $id){
  $shop=$this->role($r,'owner');$this->ready();
  $d=$r->validate(['rating'=>['required','integer','between:1,5'],'feedback'=>['required','string','min:15','max:1500']]);
  $result=DB::transaction(function()use($r,$id,$shop,$d){
   $o=DB::table('ra_wholesale_order_requests')->where('id',$id)->where('buyer_shop_id',$shop)->where('status','accepted')->lockForUpdate()->first();
   if(!$o||$o->supplier_shop_id===$shop)return 'ineligible';
   $h=DB::table('ra_wholesale_handoffs')->where('order_request_id',$id)->where('buyer_shop_id',$shop)->where('supplier_shop_id',$o->supplier_shop_id)->where('status','received')->first();
   if(!$h)return 'ineligible';
   if(DB::table('ra_wholesale_buyer_reviews')->where('order_request_id',$id)->exists())return 'duplicate';
   try {DB::table('ra_wholesale_buyer_reviews')->insert([
    'order_request_id'=>$id,'buyer_shop_id'=>$shop,'supplier_shop_id'=>$o->supplier_shop_id,'product_id'=>$o->product_id,
    'submitted_by'=>$r->user()->id,'rating'=>$d['rating'],'feedback'=>$d['feedback'],'status'=>'pending','created_at'=>now(),'updated_at'=>now()
   ]);}catch(\Illuminate\Database\UniqueConstraintViolationException $e){return 'duplicate';}
   return 'ok';
  },3);
  return redirect()->route('ra.wholesale.reviews.buyer')->with($result==='ok'?'success':'error',match($result){
   'ok'=>'Feedback submitted for moderation. It is linked to a Received handover, not a verified purchase.',
   'duplicate'=>'Feedback already submitted for this enquiry. Re-submission disabled.',
   default=>'Enquiry is not eligible for feedback, or received handover not confirmed.'});
 }
 public function supplierIndex(Request $r){
  $shop=$this->supplier($r);
  $reviews=DB::table('ra_wholesale_buyer_reviews as v')->join('ra_wholesale_products as p','p.id','=','v.product_id')
   ->join('ra_shops as b','b.id','=','v.buyer_shop_id')->where('v.supplier_shop_id',$shop)->where('v.status','approved')
   ->select('v.*','p.name as product_name','b.name as buyer_name')->orderByDesc('v.id')->paginate(25);
  return view('ra.wholesale.w43-supplier',compact('reviews'));
 }
 public function adminIndex(Request $r){
  $this->role($r,'super_admin');$this->ready();
  $reviews=DB::table('ra_wholesale_buyer_reviews as v')->join('ra_wholesale_products as p','p.id','=','v.product_id')
   ->join('ra_shops as b','b.id','=','v.buyer_shop_id')->join('ra_shops as s','s.id','=','v.supplier_shop_id')
   ->select('v.*','p.name as product_name','b.name as buyer_name','s.name as supplier_name')->orderByRaw("CASE WHEN v.status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('v.id')->paginate(40);
  return view('ra.wholesale.w43-admin',compact('reviews'));
 }
 public function moderate(Request $r,int $id){
  $this->role($r,'super_admin');$this->ready();
  $d=$r->validate(['decision'=>['required',Rule::in(['approved','hidden','rejected'])],'moderator_note'=>['required','string','min:8','max:700']]);
  $updated=DB::table('ra_wholesale_buyer_reviews')->where('id',$id)->where('status','pending')->update([
   'status'=>$d['decision'],'moderator_note'=>$d['moderator_note'],'moderated_by'=>$r->user()->id,'moderated_at'=>now(),'updated_at'=>now()
  ]);
  return redirect()->route('ra.wholesale.reviews.admin')->with($updated?'success':'error',$updated?'Moderation decision recorded. No commercial purchase verification implied.':'Review already moderated or unavailable.');
 }
}
