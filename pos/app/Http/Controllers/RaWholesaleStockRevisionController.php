<?php
namespace App\Http\Controllers;
use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
/** W42: Supplier-reported catalogue quantity ONLY. No POS inventory or stock reservations. */
class RaWholesaleStockRevisionController extends Controller {
 private function ready():void {abort_unless(Schema::hasTable('ra_wholesale_stock_revisions')&&Schema::hasTable('ra_wholesale_products')&&Schema::hasTable('ra_wholesale_supplier_applications'),503);}
 private function role(Request $r,string $role):int {
  $u=$r->user();abort_unless($u&&$u->ra_role===$role&&$u->ra_status==='active'&&!$u->trashed(),403);
  if($role==='super_admin')return 0;
  abort_unless($u->ra_shop_id&&RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);
  return (int)$u->ra_shop_id;
 }
 private function supplier(Request $r):int {
  $shop=$this->role($r,'owner');$this->ready();
  abort_unless(DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$shop)->where('status','approved')->exists(),403);
  return $shop;
 }
 public function supplierIndex(Request $r){
  $shop=$this->supplier($r);
  $products=DB::table('ra_wholesale_products')->where('ra_shop_id',$shop)->where('status','approved')->orderBy('name')->paginate(25);
  $history=DB::table('ra_wholesale_stock_revisions as a')->join('ra_wholesale_products as p','p.id','=','a.product_id')->where('a.supplier_shop_id',$shop)->select('a.*','p.sku','p.name')->orderByDesc('a.id')->limit(30)->get();
  return view('ra.wholesale.w42-supplier',compact('products','history'));
 }
 public function update(Request $r,int $id){
  $shop=$this->supplier($r);
  $d=$r->validate(['available_quantity'=>['required','integer','min:0','max:1000000'], 'expected_quantity'=>['required','integer','min:0','max:1000000'], 'reason'=>['required','string','min:8','max:300']]);
  $res=DB::transaction(function()use($shop,$id,$d,$r){
   $p=DB::table('ra_wholesale_products')->where('id',$id)->where('ra_shop_id',$shop)->where('status','approved')->lockForUpdate()->first();
   if(!$p)return 'missing';
   if((int)$p->available_quantity!==(int)$d['expected_quantity'])return 'stale';
   if((int)$p->available_quantity===(int)$d['available_quantity'])return 'same';
   $affected=DB::table('ra_wholesale_products')->where('id',$id)->where('ra_shop_id',$shop)->where('status','approved')->where('available_quantity',$d['expected_quantity'])->update(['available_quantity'=>$d['available_quantity'],'updated_at'=>now()]);
   if($affected!==1)return 'stale';
   DB::table('ra_wholesale_stock_revisions')->insert(['product_id'=>$id,'supplier_shop_id'=>$shop,'changed_by'=>$r->user()->id,'previous_quantity'=>$p->available_quantity,'new_quantity'=>$d['available_quantity'],'reason'=>$d['reason'],'created_at'=>now(),'updated_at'=>now()]);
   return 'ok';
  },3);
  return redirect()->route('ra.wholesale.stock.supplier')->with($res==='ok'?'success':'error',match($res){
   'ok'=>'Reported catalogue quantity updated; audit trail saved. NO inventory movement, stock reservation, sale, VAT or payment.',
   'stale'=>'Quantity changed since you opened the page. Refresh and retry; no change saved.',
   'same'=>'New quantity must differ from existing quantity.',default=>'Listing unavailable or not approved.'});
 }
 public function adminIndex(Request $r){
  $this->role($r,'super_admin');$this->ready();
  $history=DB::table('ra_wholesale_stock_revisions as a')->join('ra_wholesale_products as p','p.id','=','a.product_id')->join('ra_shops as s','s.id','=','a.supplier_shop_id')->select('a.*','p.sku','p.name','s.name as supplier_name')->orderByDesc('a.id')->paginate(40);
  return view('ra.wholesale.w42-admin',compact('history'));
 }
}
