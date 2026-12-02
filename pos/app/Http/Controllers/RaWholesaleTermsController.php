<?php
namespace App\Http\Controllers;
use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\UniqueConstraintViolationException;
class RaWholesaleTermsController extends Controller {
 private function owner(Request $r):int {
  $u=$r->user();abort_unless($u && $u->ra_role==='owner' && $u->ra_status==='active' && !$u->trashed() && $u->ra_shop_id,403);
  abort_unless(RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);
  $this->preflight();return (int)$u->ra_shop_id;
 }
 private function admin(Request $r):void { $u=$r->user();abort_unless($u && $u->ra_role==='super_admin' && $u->ra_status==='active' && !$u->trashed(),403);$this->preflight(); }
 private function preflight():void {foreach(['ra_wholesale_terms_proposals','ra_wholesale_order_requests','ra_wholesale_products','ra_wholesale_supplier_applications'] as $t)abort_unless(Schema::hasTable($t),503,'Wholesale terms prerequisites missing');}
 private function base(){return DB::table('ra_wholesale_order_requests as o')->join('ra_wholesale_products as p','p.id','=','o.product_id')->join('ra_shops as b','b.id','=','o.buyer_shop_id')->join('ra_shops as s','s.id','=','o.supplier_shop_id')->leftJoin('ra_wholesale_terms_proposals as t','t.order_request_id','=','o.id')
 ->select('o.id','o.buyer_shop_id','o.supplier_shop_id','o.status as enquiry_status','o.quantity','o.indicative_total','p.name as product_name','p.sku','b.name as buyer_name','s.name as supplier_name','t.id as proposal_id','t.payment_method','t.payment_timing','t.supplier_note','t.status as terms_status','t.buyer_note','t.proposed_at','t.acknowledged_at');}
 public function supplierIndex(Request $r){$shop=$this->owner($r);abort_unless(DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$shop)->where('status','approved')->exists(),403);
  $orders=$this->base()->where('o.supplier_shop_id',$shop)->where('o.status','accepted')->orderByDesc('o.id')->paginate(20);return view('ra.wholesale.w45-supplier',compact('orders')); }
 public function buyerIndex(Request $r){$shop=$this->owner($r);$orders=$this->base()->where('o.buyer_shop_id',$shop)->where('o.status','accepted')->orderByDesc('o.id')->paginate(20);return view('ra.wholesale.w45-buyer',compact('orders'));}
 public function adminIndex(Request $r){$this->admin($r);$orders=$this->base()->whereNotNull('t.id')->orderByDesc('o.id')->paginate(25);return view('ra.wholesale.w45-admin',compact('orders'));}
 public function propose(Request $r,int $id){$shop=$this->owner($r);abort_unless(DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$shop)->where('status','approved')->exists(),403);
  $data=$r->validate(['payment_method'=>['required','in:bank_transfer,card_external,cash_on_collection,other_external'],'payment_timing'=>['required','in:before_dispatch,on_collection,net_7,net_30,discuss_offline'],'supplier_note'=>['required','string','min:10','max:700']]);
  $out=DB::transaction(function()use($id,$shop,$r,$data){$o=DB::table('ra_wholesale_order_requests')->where('id',$id)->lockForUpdate()->first();if(!$o || (int)$o->supplier_shop_id!==$shop)abort(404);
   abort_unless($o->status==='accepted',409,'Only accepted enquiries are eligible');if(DB::table('ra_wholesale_terms_proposals')->where('order_request_id',$id)->exists())return false;
   try{DB::table('ra_wholesale_terms_proposals')->insert(['order_request_id'=>$id,'buyer_shop_id'=>$o->buyer_shop_id,'supplier_shop_id'=>$shop,'payment_method'=>$data['payment_method'],'payment_timing'=>$data['payment_timing'],'supplier_note'=>$data['supplier_note'],'status'=>'proposed','proposed_by'=>$r->user()->id,'proposed_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);}catch(UniqueConstraintViolationException $e){return false;}
   return true;},3);
  return redirect()->route('ra.wholesale.terms.supplier')->with($out?'success':'error',$out?'Payment terms proposal recorded for buyer discussion; no payment requested or collected.':'A proposal already exists for this enquiry.'); }
 public function acknowledge(Request $r,int $id){$shop=$this->owner($r);$data=$r->validate(['buyer_note'=>['required','string','min:5','max:700']]);
  $out=DB::transaction(function()use($id,$shop,$r,$data){$o=DB::table('ra_wholesale_order_requests')->where('id',$id)->lockForUpdate()->first();if(!$o || (int)$o->buyer_shop_id!==$shop)abort(404);
   abort_unless($o->status==='accepted',409);$t=DB::table('ra_wholesale_terms_proposals')->where('order_request_id',$id)->lockForUpdate()->first();if(!$t||$t->status!=='proposed')return false;
   return DB::table('ra_wholesale_terms_proposals')->where('id',$t->id)->where('status','proposed')->update(['status'=>'acknowledged','acknowledged_by'=>$r->user()->id,'acknowledged_at'=>now(),'buyer_note'=>$data['buyer_note'],'updated_at'=>now()])===1;},3);
  return redirect()->route('ra.wholesale.terms.buyer')->with($out?'success':'error',$out?'Proposal acknowledged for discussion only. This is not agreement to pay or an invoice.':'Proposal missing or already acknowledged.'); }
}
