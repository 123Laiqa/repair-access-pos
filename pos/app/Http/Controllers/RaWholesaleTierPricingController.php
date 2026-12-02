<?php
namespace App\Http\Controllers;
use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
/** W31: manually moderated indicative wholesale unit price tiers, not checkout or VAT calculation. */
class RaWholesaleTierPricingController extends Controller {
 private function role(Request $r,string $role): int {
  $u=$r->user();abort_unless($u && $u->ra_status==='active' && !$u->trashed() && $u->ra_role===$role,403);
  if($role==='super_admin')return 0;
  abort_unless($u->ra_shop_id && RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);
  return (int)$u->ra_shop_id;
 }
 private function ready(): void {abort_unless(Schema::hasTable('ra_wholesale_products') && Schema::hasTable('ra_wholesale_supplier_applications') && Schema::hasTable('ra_wholesale_price_tiers'),503,'W31 migration required');}
 private function supplier(Request $r): int {
  $s=$this->role($r,'owner');$this->ready();
  abort_unless(DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$s)->where('status','approved')->exists(),403);
  return $s;
 }
 public function supplierIndex(Request $r) {
  $shop=$this->supplier($r);
  $products=DB::table('ra_wholesale_products')->where('ra_shop_id',$shop)->where('status','approved')->orderBy('name')->get(['id','name','sku','unit_price','min_order_quantity']);
  $tiers=DB::table('ra_wholesale_price_tiers as t')->join('ra_wholesale_products as p','p.id','=','t.ra_wholesale_product_id')->where('t.ra_shop_id',$shop)->select('t.*','p.name as product_name','p.sku')->orderByDesc('t.id')->paginate(25);
  return view('ra.wholesale.w31-supplier',compact('products','tiers'));
 }
 public function submit(Request $r) {
  $shop=$this->supplier($r);
  $data=$r->validate(['product_id'=>['required','integer','min:1'], 'min_quantity'=>['required','integer','min:2','max:100000'], 'unit_price'=>['required','numeric','gt:0','max:999999.99','decimal:0,2']]);
  $res=DB::transaction(function()use($shop,$data,$r){
   $p=DB::table('ra_wholesale_products')->where('id',$data['product_id'])->where('ra_shop_id',$shop)->where('status','approved')->lockForUpdate()->first();
   if(!$p)return 'product';
   if((int)$data['min_quantity'] <= (int)$p->min_order_quantity)return 'moq';
   // Tier prices must be below the base price; cannot modify base product pricing.
   if(round((float)$data['unit_price'],2)>=round((float)$p->unit_price,2))return 'price';
   if(DB::table('ra_wholesale_price_tiers')->where('ra_wholesale_product_id',$p->id)->where('min_quantity',$data['min_quantity'])->exists())return 'duplicate';
   DB::table('ra_wholesale_price_tiers')->insert(['ra_wholesale_product_id'=>$p->id,'ra_shop_id'=>$shop,'min_quantity'=>$data['min_quantity'],'unit_price'=>$data['unit_price'],'status'=>'pending','submitted_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);
   return 'ok';
  });
  if($res!=='ok')return back()->withInput()->with('error',match($res){'product'=>'Product not approved or not owned by your shop.','moq'=>'Tier threshold must exceed product minimum order quantity.','price'=>'Tier unit price must be below the product base price.',default=>'A tier for this product and quantity already exists.'});
  return redirect()->route('ra.wholesale.tiers.supplier')->with('success','Discount tier submitted for Superadmin review. Not shown to buyers until approved.');
 }
 public function review(Request $r) {
  $this->role($r,'super_admin');$this->ready();
  $tiers=DB::table('ra_wholesale_price_tiers as t')->join('ra_wholesale_products as p','p.id','=','t.ra_wholesale_product_id')->join('ra_shops as s','s.id','=','t.ra_shop_id')->select('t.*','p.name as product_name','p.sku','p.unit_price as base_price','p.min_order_quantity as base_moq','p.status as product_status','s.name as supplier_shop')->orderByRaw("CASE WHEN t.status='pending' THEN 0 ELSE 1 END")->orderByDesc('t.id')->paginate(30);
  return view('ra.wholesale.w31-review',compact('tiers'));
 }
 public function decide(Request $r,int $id) {
  $this->role($r,'super_admin');$this->ready();
  $data=$r->validate(['decision'=>['required',Rule::in(['approved','rejected'])],'review_note'=>['required','string','max:1000']]);
  $ok=DB::transaction(function()use($r,$id,$data){
   $t=DB::table('ra_wholesale_price_tiers')->where('id',$id)->lockForUpdate()->first();if(!$t||$t->status!=='pending')return false;
   $p=DB::table('ra_wholesale_products')->where('id',$t->ra_wholesale_product_id)->where('ra_shop_id',$t->ra_shop_id)->where('status','approved')->first();
   if(!$p || !DB::table('ra_wholesale_supplier_applications')->where('ra_shop_id',$t->ra_shop_id)->where('status','approved')->exists())return false;
   if($data['decision']==='approved' && ((int)$t->min_quantity<=(int)$p->min_order_quantity || round((float)$t->unit_price,2)>=round((float)$p->unit_price,2)))return false;
   return DB::table('ra_wholesale_price_tiers')->where('id',$id)->where('status','pending')->update(['status'=>$data['decision'],'review_note'=>$data['review_note'],'reviewed_by'=>$r->user()->id,'reviewed_at'=>now(),'updated_at'=>now()])===1;
  });
  return redirect()->route('ra.wholesale.tiers.review')->with($ok?'success':'error',$ok?'Price tier review recorded. Buyer pricing is informational only.':'Not pending, or supplier/product no longer eligible.');
 }
 public function buyer(Request $r) {
  $shop=$this->role($r,'owner');$this->ready();
  $tiers=DB::table('ra_wholesale_price_tiers as t')->join('ra_wholesale_products as p','p.id','=','t.ra_wholesale_product_id')->join('ra_wholesale_supplier_applications as a','a.ra_shop_id','=','t.ra_shop_id')->join('ra_shops as s','s.id','=','t.ra_shop_id')->where('t.status','approved')->where('p.status','approved')->where('a.status','approved')->where('t.ra_shop_id','!=',$shop)->select('t.id','t.min_quantity','t.unit_price','p.id as product_id','p.name as product_name','p.sku','p.unit_price as base_price','p.min_order_quantity as base_moq','s.name as supplier_shop')->orderBy('p.name')->orderBy('t.min_quantity')->paginate(25);
  return view('ra.wholesale.w31-buyer',compact('tiers'));
 }
}
