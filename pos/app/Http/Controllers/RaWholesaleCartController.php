<?php
namespace App\Http\Controllers;

use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\UniqueConstraintViolationException;

/** W44: nonbinding cart-to-W28 enquiries; no payment, supplier obligation, stock hold, VAT or invoice. */
class RaWholesaleCartController extends Controller
{
 private function owner(Request $request): int {
  $u=$request->user();abort_unless($u && $u->ra_role==='owner' && $u->ra_status==='active' && !$u->trashed() && $u->ra_shop_id,403);
  abort_unless(RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);
  foreach(['ra_wholesale_cart_items','ra_wholesale_cart_batches','ra_wholesale_products','ra_wholesale_order_requests','ra_wholesale_supplier_applications'] as $t)abort_unless(Schema::hasTable($t),503,'Wholesale cart prerequisites missing');
  return (int)$u->ra_shop_id;
 }
 private function availableProducts(int $shop){
  return DB::table('ra_wholesale_products as p')->join('ra_wholesale_supplier_applications as a','a.ra_shop_id','=','p.ra_shop_id')->join('ra_shops as s','s.id','=','p.ra_shop_id')
   ->where('p.status','approved')->where('a.status','approved')->where('s.status','approved')->where('p.ra_shop_id','!=',$shop)
   ->select('p.id','p.name','p.sku','p.ra_shop_id','p.unit_price','p.available_quantity','p.min_order_quantity','s.name as supplier_name');
 }
 public function index(Request $request){
  $shop=$this->owner($request);
  $products=$this->availableProducts($shop)->orderBy('s.name')->orderBy('p.name')->limit(250)->get();
  $items=DB::table('ra_wholesale_cart_items as c')->join('ra_wholesale_products as p','p.id','=','c.product_id')->leftJoin('ra_shops as s','s.id','=','p.ra_shop_id')
   ->where('c.buyer_shop_id',$shop)->select('c.id','c.product_id','c.quantity','p.name','p.sku','p.unit_price','p.available_quantity','p.min_order_quantity','p.ra_shop_id','p.status','s.name as supplier_name')->orderBy('p.ra_shop_id')->orderBy('p.name')->get();
  $batches=DB::table('ra_wholesale_cart_batches')->where('buyer_shop_id',$shop)->orderByDesc('id')->limit(8)->get();
  $token=bin2hex(random_bytes(16));
  return view('ra.wholesale.w44-cart',compact('products','items','batches','token'));
 }
 public function add(Request $request){
  $shop=$this->owner($request);
  $data=$request->validate(['product_id'=>['required','integer','min:1'],'quantity'=>['required','integer','min:1','max:100000']]);
  $result=DB::transaction(function()use($data,$shop,$request){
   $p=DB::table('ra_wholesale_products')->where('id',$data['product_id'])->lockForUpdate()->first();
   if(!$p || $p->status!=='approved' || (int)$p->ra_shop_id===$shop)return 'unavailable';
   if(!RaShop::whereKey($p->ra_shop_id)->where('status','approved')->exists() || !DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$p->ra_shop_id)->where('status','approved')->exists())return 'unavailable';
   if($data['quantity']<(int)$p->min_order_quantity || $data['quantity']>(int)$p->available_quantity)return 'qty';
   $exists=DB::table('ra_wholesale_cart_items')->where('buyer_shop_id',$shop)->where('product_id',$p->id)->exists();
   if($exists){DB::table('ra_wholesale_cart_items')->where('buyer_shop_id',$shop)->where('product_id',$p->id)->update(['quantity'=>$data['quantity'],'updated_by'=>$request->user()->id,'updated_at'=>now()]);}
   else {try{DB::table('ra_wholesale_cart_items')->insert(['buyer_shop_id'=>$shop,'product_id'=>$p->id,'quantity'=>$data['quantity'],'updated_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);}catch(UniqueConstraintViolationException $e){return 'retry';}}
   return 'ok';
  });
  return redirect()->route('ra.wholesale.cart.index')->with($result==='ok'?'success':'error',match($result){'ok'=>'Cart line saved. No order, reservation or payment created.','qty'=>'Quantity is outside supplier reported availability or MOQ.','retry'=>'Another update occurred; refresh and try again.',default=>'Supplier or listing is not currently approved.'});
 }
 public function remove(Request $request,int $product){
  $shop=$this->owner($request);DB::table('ra_wholesale_cart_items')->where('buyer_shop_id',$shop)->where('product_id',$product)->delete();
  return redirect()->route('ra.wholesale.cart.index')->with('success','Line removed from draft cart.');
 }
 public function submit(Request $request){
  $shop=$this->owner($request);
  $data=$request->validate(['batch_key'=>['required','string','size:32','regex:/^[a-f0-9]{32}$/'],'buyer_note'=>['nullable','string','max:600']]);
  $result=DB::transaction(function()use($shop,$request,$data){
   if(DB::table('ra_wholesale_cart_batches')->where('buyer_shop_id',$shop)->where('batch_key',$data['batch_key'])->exists())return ['code'=>'duplicate'];
   // Lock cart lines, then products in deterministic order to keep multi-line submissions atomic.
   $lines=DB::table('ra_wholesale_cart_items')->where('buyer_shop_id',$shop)->orderBy('product_id')->lockForUpdate()->get();
   if($lines->isEmpty())return ['code'=>'empty'];
   if($lines->count()>25)return ['code'=>'limit'];
   $prepared=[];$suppliers=[];$totalCents=0;
   foreach($lines as $line){
    $p=DB::table('ra_wholesale_products')->where('id',$line->product_id)->lockForUpdate()->first();
    if(!$p||$p->status!=='approved'||(int)$p->ra_shop_id===$shop||$line->quantity<(int)$p->min_order_quantity||$line->quantity>(int)$p->available_quantity)return ['code'=>'changed'];
    if(!RaShop::whereKey($p->ra_shop_id)->where('status','approved')->exists() || !DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$p->ra_shop_id)->where('status','approved')->exists())return ['code'=>'changed'];
    // Reject unexpected money formats; use integer pennies for totals to avoid float drift.
    if(!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/',(string)$p->unit_price))return ['code'=>'changed'];
    $price=explode('.',(string)$p->unit_price);$priceCents=(int)$price[0]*100+(int)str_pad($price[1]??'0',2,'0');
    $lineCents=$priceCents*(int)$line->quantity;$totalCents+=$lineCents;
    if($totalCents>9999999999999)return ['code'=>'limit'];
    $suppliers[(int)$p->ra_shop_id]=true;
    $prepared[]=['p'=>$p,'quantity'=>(int)$line->quantity,'cents'=>$lineCents];
   }
   $fmt=static fn(int $c)=>sprintf('%d.%02d',intdiv($c,100),$c%100);
   try{
    $batchId=DB::table('ra_wholesale_cart_batches')->insertGetId(['buyer_shop_id'=>$shop,'submitted_by'=>$request->user()->id,'batch_key'=>$data['batch_key'],'line_count'=>count($prepared),'supplier_count'=>count($suppliers),'indicative_total'=>$fmt($totalCents),'created_at'=>now(),'updated_at'=>now()]);
    foreach($prepared as $line){$p=$line['p'];$key='w44_'.$batchId.'_'.$p->id;
     DB::table('ra_wholesale_order_requests')->insert(['buyer_shop_id'=>$shop,'supplier_shop_id'=>$p->ra_shop_id,'product_id'=>$p->id,'requested_by'=>$request->user()->id,'request_key'=>$key,'quantity'=>$line['quantity'],'quoted_unit_price'=>$p->unit_price,'indicative_total'=>$fmt($line['cents']),'buyer_note'=>'Batch #'.$batchId.' — '.($data['buyer_note']??'Multi-supplier cart enquiry'),'status'=>'requested','created_at'=>now(),'updated_at'=>now()]);
    }
   }catch(UniqueConstraintViolationException $e){throw $e;}
   DB::table('ra_wholesale_cart_items')->where('buyer_shop_id',$shop)->delete();
   return ['code'=>'ok','batch'=>$batchId,'lines'=>count($prepared),'suppliers'=>count($suppliers)];
  },3);
  if($result['code']!=='ok')return redirect()->route('ra.wholesale.cart.index')->with('error',match($result['code']){
   'duplicate'=>'This batch was already sent; check recent batches and enquiries.','empty'=>'Cart is empty.','changed'=>'One or more supplier listings changed; update your cart quantities before trying again.','limit'=>'Cart is too large. Maximum 25 lines.',default=>'Cart submission unavailable.'});
  return redirect()->route('ra.wholesale.cart.index')->with('success',"Batch #{$result['batch']} submitted: {$result['lines']} separate non-binding enquiries across {$result['suppliers']} supplier(s). No sale, payment, invoice or stock reservation.");
 }
}
