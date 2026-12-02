<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/** W28: human-to-human non-binding wholesale requests only. No stock reservation, financial obligation, checkout, shipment, invoices or payouts. */
class RaWholesaleOrderController extends Controller
{
 private function ready(): void {
  abort_unless(Schema::hasTable('ra_wholesale_supplier_applications')&&Schema::hasTable('ra_wholesale_products')&&Schema::hasTable('ra_wholesale_order_requests'),503,'W26-W28 migrations required');
 }
 private function owner(Request $request): int {
  $u=$request->user();abort_unless($u && $u->ra_role==='owner' && $u->ra_status==='active' && !$u->trashed() && $u->ra_shop_id,403);
  abort_unless(RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);
  return (int)$u->ra_shop_id;
 }
 private function supplier(Request $request): int {
  $id=$this->owner($request);$this->ready();
  abort_unless(DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$id)->where('status','approved')->exists(),403);
  return $id;
 }
 private function admin(Request $request): void {
  $u=$request->user();abort_unless($u && $u->ra_role==='super_admin' && $u->ra_status==='active' && !$u->trashed(),403);
 }
 public function buyerIndex(Request $request){
  $id=$this->owner($request);$this->ready();
  $products=DB::table('ra_wholesale_products as p')
   ->join('ra_wholesale_supplier_applications as a','a.ra_shop_id','=','p.ra_shop_id')
   ->join('ra_shops as s','s.id','=','p.ra_shop_id')
   ->where('p.status','approved')->where('a.status','approved')->where('s.status','approved')->where('p.ra_shop_id','!=',$id)
   ->select('p.id','p.name','p.sku','p.unit_price','p.available_quantity','p.min_order_quantity','p.ra_shop_id','s.name as supplier_name')
   ->orderBy('p.name')->limit(200)->get();
  $orders=DB::table('ra_wholesale_order_requests as o')
   ->join('ra_wholesale_products as p','p.id','=','o.product_id')
   ->leftJoin('ra_shops as s','s.id','=','o.supplier_shop_id')
   ->where('o.buyer_shop_id',$id)->select('o.*','p.name as product_name','p.sku','s.name as supplier_name')
   ->orderByDesc('o.id')->paginate(25);
  return view('ra.wholesale.orders-buyer',compact('products','orders'));
 }
 public function buyerStore(Request $request){
  $id=$this->owner($request);$this->ready();
  $data=$request->validate([
   'product_id'=>['required','integer','min:1'],
   'quantity'=>['required','integer','min:1','max:100000'],
   'buyer_note'=>['nullable','string','max:1000'],
   'request_key'=>['required','string','min:20','max:64','regex:/^[A-Za-z0-9_-]+$/'],
  ]);
  $result=DB::transaction(function()use($data,$request,$id){
   if(DB::table('ra_wholesale_order_requests')->where('buyer_shop_id',$id)->where('request_key',$data['request_key'])->exists())return 'duplicate';
   $p=DB::table('ra_wholesale_products')->where('id',$data['product_id'])->lockForUpdate()->first();
   if(!$p || $p->status!=='approved' || (int)$p->ra_shop_id===$id)return 'unavailable';
   $supplier=DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$p->ra_shop_id)->where('status','approved')->exists();
   $supplierShop=RaShop::whereKey($p->ra_shop_id)->where('status','approved')->exists();
   if(!$supplier||!$supplierShop)return 'unavailable';
   if($data['quantity'] < (int)$p->min_order_quantity)return 'moq';
   if($data['quantity'] > (int)$p->available_quantity)return 'quantity';
   $total=number_format(round((float)$p->unit_price * $data['quantity'],2),2,'.','');
   try {
    DB::table('ra_wholesale_order_requests')->insert([
     'buyer_shop_id'=>$id,'supplier_shop_id'=>$p->ra_shop_id,'product_id'=>$p->id,
     'requested_by'=>$request->user()->id,'request_key'=>$data['request_key'],'quantity'=>$data['quantity'],
     'quoted_unit_price'=>$p->unit_price,'indicative_total'=>$total,'buyer_note'=>$data['buyer_note']??null,
     'status'=>'requested','created_at'=>now(),'updated_at'=>now(),
    ]);
   } catch(\Illuminate\Database\UniqueConstraintViolationException $e){return 'duplicate';}
   return 'ok';
  });
  if($result!=='ok')return back()->withInput()->with('error',match($result){
   'duplicate'=>'This request was already submitted. Please check My Requests.',
   'moq'=>'Requested quantity is below supplier minimum order quantity.',
   'quantity'=>'Quantity exceeds the supplier-reported available quantity. No request created.',
   default=>'Listing unavailable or supplier approval has changed. No request created.'
  });
  return redirect()->route('ra.wholesale.orders.buyer')->with('success','Order enquiry sent to supplier. No sale, stock hold, invoice or payment created.');
 }
 public function buyerCancel(Request $request,int $id){
  $shop=$this->owner($request);$this->ready();
  $updated=DB::table('ra_wholesale_order_requests')->where('id',$id)->where('buyer_shop_id',$shop)->where('status','requested')
   ->update(['status'=>'cancelled','cancelled_by'=>$request->user()->id,'cancelled_at'=>now(),'updated_at'=>now()]);
  return redirect()->route('ra.wholesale.orders.buyer')->with($updated?'success':'error',$updated?'Request cancelled. No financial or stock changes.':'Request not found or can no longer be cancelled.');
 }
 public function supplierIndex(Request $request){
  $id=$this->supplier($request);
  $orders=DB::table('ra_wholesale_order_requests as o')
   ->join('ra_wholesale_products as p','p.id','=','o.product_id')
   ->leftJoin('ra_shops as s','s.id','=','o.buyer_shop_id')
   ->where('o.supplier_shop_id',$id)->select('o.*','p.name as product_name','p.sku','s.name as buyer_name')
   ->orderByRaw("CASE WHEN o.status = 'requested' THEN 0 ELSE 1 END")->orderByDesc('o.id')->paginate(25);
  return view('ra.wholesale.orders-supplier',compact('orders'));
 }
 public function supplierDecide(Request $request,int $id){
  $shop=$this->supplier($request);
  $data=$request->validate(['decision'=>['required',Rule::in(['accepted','rejected'])],'supplier_note'=>['required','string','max:1000']]);
  // W56: serialize acceptances by locking the supplier listing first.
  // Only accepted and not buyer-confirmed Received enquiries count towards the exposure cap.
  $result=DB::transaction(function()use($shop,$id,$data,$request){
   $lookup=DB::table('ra_wholesale_order_requests')->where('id',$id)->where('supplier_shop_id',$shop)->first();
   if(!$lookup||$lookup->status!=='requested')return 'changed';
   $product=DB::table('ra_wholesale_products')->where('id',$lookup->product_id)->where('ra_shop_id',$shop)->lockForUpdate()->first();
   if(!$product||$product->status!=='approved')return 'changed';
   $order=DB::table('ra_wholesale_order_requests')->where('id',$id)->where('supplier_shop_id',$shop)->lockForUpdate()->first();
   if(!$order||$order->status!=='requested'||(int)$order->product_id!==(int)$product->id)return 'changed';
   $supplierApproved=DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$shop)->where('status','approved')->exists();
   if(!$supplierApproved||!RaShop::whereKey($shop)->where('status','approved')->exists())return 'changed';
   if($data['decision']==='accepted'){
    if(!Schema::hasTable('ra_wholesale_handoffs'))return 'missing_w32';
    $accepted=(int)DB::table('ra_wholesale_order_requests as o')
     ->leftJoin('ra_wholesale_handoffs as h','h.order_request_id','=','o.id')
     ->where('o.supplier_shop_id',$shop)->where('o.product_id',$product->id)->where('o.status','accepted')
     ->where(function($q){$q->whereNull('h.status')->orWhere('h.status','!=','received');})
     ->sum('o.quantity');
    if((int)$order->quantity + $accepted > (int)$product->available_quantity)return 'overexposed';
   }
   $updated=DB::table('ra_wholesale_order_requests')->where('id',$id)->where('supplier_shop_id',$shop)->where('status','requested')->update([
    'status'=>$data['decision'],'supplier_note'=>$data['supplier_note'],'decided_by'=>$request->user()->id,'decided_at'=>now(),'updated_at'=>now()
   ]);
   return $updated===1?'ok':'changed';
  },3);
  $notice=match($result){
   'ok'=>'Supplier decision recorded. No invoice, stock hold or payment was created.',
   'overexposed'=>'Cannot accept: accepted enquiries still awaiting buyer receipt would exceed supplier-reported quantity. Review availability and existing accepted requests; no stock is reserved.',
   'missing_w32'=>'Handover tracking is required for safe acceptance exposure checks.',
   default=>'Order missing, changed, or no longer eligible.'
  };
  return redirect()->route('ra.wholesale.orders.supplier')->with($result==='ok'?'success':'error',$notice);
 }
 public function adminIndex(Request $request){
  $this->admin($request);$this->ready();
  $orders=DB::table('ra_wholesale_order_requests as o')
   ->join('ra_wholesale_products as p','p.id','=','o.product_id')
   ->leftJoin('ra_shops as b','b.id','=','o.buyer_shop_id')
   ->leftJoin('ra_shops as s','s.id','=','o.supplier_shop_id')
   ->select('o.*','p.name as product_name','b.name as buyer_name','s.name as supplier_name')
   ->orderByDesc('o.id')->paginate(40);
  return view('ra.wholesale.orders-admin',compact('orders'));
 }
}
