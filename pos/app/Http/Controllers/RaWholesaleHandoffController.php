<?php
namespace App\Http\Controllers;
use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
/** W32: manual supplier-reported handover notes on accepted W28 enquiries. No fulfilment system, stock or money changes. */
class RaWholesaleHandoffController extends Controller {
 private function ready(): void {abort_unless(Schema::hasTable('ra_wholesale_handoffs') && Schema::hasTable('ra_wholesale_order_requests'),503,'W28/W32 schema required');}
 private function role(Request $r,string $role): int {
  $u=$r->user();abort_unless($u&&$u->ra_status==='active'&&!$u->trashed()&&$u->ra_role===$role,403);
  if($role==='super_admin')return 0;
  abort_unless($u->ra_shop_id&&RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);
  return (int)$u->ra_shop_id;
 }
 private function supplier(Request $r): int {
  $shop=$this->role($r,'owner');$this->ready();
  abort_unless(DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$shop)->where('status','approved')->exists(),403);
  return $shop;
 }
 private function orders(string $scope,int $shop) {
  $q=DB::table('ra_wholesale_order_requests as o')
  ->join('ra_wholesale_products as p','p.id','=','o.product_id')
  ->leftJoin('ra_shops as b','b.id','=','o.buyer_shop_id')
  ->leftJoin('ra_shops as s','s.id','=','o.supplier_shop_id')
  ->leftJoin('ra_wholesale_handoffs as h','h.order_request_id','=','o.id')
  ->where('o.status','accepted')
  ->select('o.id','o.quantity','o.indicative_total','o.buyer_shop_id','o.supplier_shop_id','o.status as enquiry_status','p.name as product_name','p.sku','b.name as buyer_name','s.name as supplier_name','h.status as handoff_status','h.carrier','h.tracking_reference','h.supplier_note','h.dispatched_at','h.received_at');
  if($scope==='buyer')$q->where('o.buyer_shop_id',$shop);
  if($scope==='supplier')$q->where('o.supplier_shop_id',$shop);
  return $q->orderByDesc('o.id')->paginate(25);
 }
 public function supplierIndex(Request $r) {$shop=$this->supplier($r);$orders=$this->orders('supplier',$shop);return view('ra.wholesale.w32-supplier',compact('orders'));}
 public function buyerIndex(Request $r) {$shop=$this->role($r,'owner');$this->ready();$orders=$this->orders('buyer',$shop);return view('ra.wholesale.w32-buyer',compact('orders'));}
 public function adminIndex(Request $r) {$this->role($r,'super_admin');$this->ready();$orders=$this->orders('admin',0);return view('ra.wholesale.w32-admin',compact('orders'));}
 public function supplierUpdate(Request $r,int $id) {
  $shop=$this->supplier($r);
  $data=$r->validate(['action'=>['required',Rule::in(['preparing','dispatched'])], 'carrier'=>['nullable','string','max:100'], 'tracking_reference'=>['nullable','string','max:150'], 'supplier_note'=>['required','string','max:1000']]);
  $result=DB::transaction(function()use($shop,$id,$data,$r){
   $order=DB::table('ra_wholesale_order_requests')->where('id',$id)->where('supplier_shop_id',$shop)->where('status','accepted')->lockForUpdate()->first();
   if(!$order)return 'not_allowed';
   if(!DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$shop)->where('status','approved')->exists())return 'not_allowed';
   $h=DB::table('ra_wholesale_handoffs')->where('order_request_id',$id)->lockForUpdate()->first();
   if($h && in_array($h->status,['dispatched','received'],true))return 'locked';
   if($data['action']==='dispatched' && (empty($data['carrier'])||empty($data['tracking_reference'])))return 'tracking_required';
   $new=['status'=>$data['action'],'carrier'=>$data['action']==='dispatched'?$data['carrier']:null,'tracking_reference'=>$data['action']==='dispatched'?$data['tracking_reference']:null,'supplier_note'=>$data['supplier_note'],'last_updated_by'=>$r->user()->id,'updated_at'=>now()];
   if($data['action']==='dispatched')$new['dispatched_at']=now();
   if($h){DB::table('ra_wholesale_handoffs')->where('id',$h->id)->where('status','preparing')->update($new);}
   else{DB::table('ra_wholesale_handoffs')->insert($new+['order_request_id'=>$id,'buyer_shop_id'=>$order->buyer_shop_id,'supplier_shop_id'=>$shop,'created_at'=>now()]);}
   return 'ok';
  });
  return redirect()->route('ra.wholesale.handoffs.supplier')->with($result==='ok'?'success':'error',match($result){'ok'=>'Supplier-reported handover saved. Stock, invoice and payment unchanged.','locked'=>'Dispatch already reported; updates are locked.','tracking_required'=>'A carrier and reference are required for reported dispatch.',default=>'Only accepted enquiries owned by your supplier can be updated.'});
 }
 public function buyerConfirm(Request $r,int $id) {
  $shop=$this->role($r,'owner');$this->ready();
  $result=DB::transaction(function()use($shop,$id,$r){
   $o=DB::table('ra_wholesale_order_requests')->where('id',$id)->where('buyer_shop_id',$shop)->where('status','accepted')->lockForUpdate()->first();if(!$o)return false;
   $h=DB::table('ra_wholesale_handoffs')->where('order_request_id',$id)->where('buyer_shop_id',$shop)->lockForUpdate()->first();if(!$h||$h->status!=='dispatched')return false;
   return DB::table('ra_wholesale_handoffs')->where('id',$h->id)->where('status','dispatched')->update(['status'=>'received','received_by'=>$r->user()->id,'received_at'=>now(),'updated_at'=>now()])===1;
  });
  return redirect()->route('ra.wholesale.handoffs.buyer')->with($result?'success':'error',$result?'Buyer receipt confirmation recorded; not a goods receipt/stock adjustment.':'Only a reported dispatch for your shop can be confirmed.');
 }
}
