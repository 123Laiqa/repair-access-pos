<?php
namespace App\Http\Controllers;
use App\Models\RaBranch;
use App\Models\RaShop;
use App\Support\RaStockLocationHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class RaStockControlsController extends Controller {
 private function context(Request $r): array {
  $u=$r->user();abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager'],true),403);
  abort_unless(RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);
  $b=RaBranch::where('ra_shop_id',$u->ra_shop_id)->where('is_active',true);
  if($u->ra_role!=='owner')$b->whereHas('employees',fn($q)=>$q->where('users.id',$u->id)->where('ra_branch_user.ra_shop_id',$u->ra_shop_id));
  return [(int)$u->ra_shop_id,$b->get(),(int)$u->id];
 }
 private function branch($bs,int $id): void {abort_unless($bs->contains('id',$id),403,'Branch not assigned');}
 private function product(int $shop,int $id) { $p=DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$id)->lockForUpdate()->first();abort_unless($p,404);return $p;}
 private function stock(int $shop,int $branch,int $product) {
  DB::table('ra_stocks')->insertOrIgnore(['ra_shop_id'=>$shop,'ra_branch_id'=>$branch,'ra_product_id'=>$product,'quantity'=>0,'created_at'=>now(),'updated_at'=>now()]);
  return DB::table('ra_stocks')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)->where('ra_product_id',$product)->lockForUpdate()->first();
 }
 // Reserved stock stays protected until explicitly released, including expired holds.
 // Call while holding the product and branch-stock locks used by reservation creation.
 private function reservedStock(int $shop,int $branch,int $product) {
  return DB::table('ra_stripe_stock_reservations')
   ->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)
   ->where('ra_product_id',$product)->where('status','reserved');
 }
 private function move(int $shop,int $branch,int $product,int $actor,int $change,string $reason,?string $serial=null): void {
  DB::table('ra_stock_movements')->insert(['ra_shop_id'=>$shop,'ra_branch_id'=>$branch,'ra_product_id'=>$product,'user_id'=>$actor,'quantity_change'=>$change,'reason'=>$reason,'serial'=>$serial,'created_at'=>now(),'updated_at'=>now()]);
 }
 private function audit(int $shop,int $actor,string $action,array $details): void {DB::table('ra_audit_logs')->insert(['ra_shop_id'=>$shop,'actor_id'=>$actor,'action'=>$action,'details'=>json_encode($details),'created_at'=>now(),'updated_at'=>now()]);}
 public function index(Request $r) {
  [$shop,$branches]=$this->context($r);$ids=$branches->pluck('id')->all();
  $validator=validator($r->query(),[
   'counts_page'=>'nullable|integer|min:1|max:1000000',
   'transfers_page'=>'nullable|integer|min:1|max:1000000',
   'low_page'=>'nullable|integer|min:1|max:1000000',
  ]);
  if($validator->fails()){
   if($r->expectsJson())throw new ValidationException($validator);
   return redirect()->route('ra.stock.index')->withErrors($validator);
  }
  $pages=[];
  foreach($validator->validated() as $name=>$value)if($value!==null && (int)$value>1)$pages[$name]=(int)$value;
  $products=DB::table('ra_products')->where('ra_shop_id',$shop)->orderBy('name')->get();
  $counts=DB::table('ra_stock_counts as c')->join('ra_products as p',fn($j)=>$j->on('p.id','=','c.ra_product_id')->on('p.ra_shop_id','=','c.ra_shop_id'))->where('c.ra_shop_id',$shop)->whereIn('c.ra_branch_id',$ids)->select('c.*','p.name as product')->orderByDesc('c.id')->paginate(35,['*'],'counts_page',$pages['counts_page']??1)->appends($pages)->fragment('stock-count-history');
  $transfers=DB::table('ra_stock_transfers as t')->join('ra_products as p',fn($j)=>$j->on('p.id','=','t.ra_product_id')->on('p.ra_shop_id','=','t.ra_shop_id'))->where('t.ra_shop_id',$shop)->where(function($q)use($ids){$q->whereIn('t.source_branch_id',$ids)->orWhereIn('t.destination_branch_id',$ids);})->select('t.*','p.name as product')->orderByDesc('t.id')->paginate(35,['*'],'transfers_page',$pages['transfers_page']??1)->appends($pages)->fragment('stock-transfer-history');
  $branchNames=RaStockLocationHistory::forShop($shop)->pluck('name','id');
  // Preserve the existing recorded-stock basis: collection holds are already
  // deducted from quantity, while Stripe reservations remain separate.
  $low=DB::table('ra_stock_thresholds as t')
   ->join('ra_products as p',fn($j)=>$j->on('p.id','=','t.ra_product_id')->on('p.ra_shop_id','=','t.ra_shop_id'))
   ->join('ra_branches as b',fn($j)=>$j->on('b.id','=','t.ra_branch_id')->on('b.ra_shop_id','=','t.ra_shop_id'))
   ->leftJoin('ra_stocks as s',fn($j)=>$j->on('s.ra_shop_id','=','t.ra_shop_id')->on('s.ra_product_id','=','t.ra_product_id')->on('s.ra_branch_id','=','t.ra_branch_id'))
   ->where('t.ra_shop_id',$shop)->whereIn('t.ra_branch_id',$ids)->where('t.minimum_quantity','>',0)
   ->whereRaw('COALESCE(s.quantity,0) <= t.minimum_quantity')
   ->select('t.*','p.name as product','b.name as branch_name')->selectRaw('COALESCE(s.quantity,0) as quantity')
   ->orderBy('b.name')->orderBy('p.name')->orderBy('t.id')
   ->paginate(100,['*'],'low_page',$pages['low_page']??1)->appends($pages)->fragment('low-stock-alerts');
  return response()->view('ra.operations.stock_controls',compact('branches','branchNames','products','counts','transfers','low'))
   ->header('Cache-Control','private, no-store');
 }
 public function threshold(Request $r){[$shop,$bs,$actor]=$this->context($r);$d=$r->validate(['branch_id'=>'required|integer','product_id'=>'required|integer','minimum_quantity'=>'required|integer|between:0,1000000']);$this->branch($bs,(int)$d['branch_id']);DB::transaction(function()use($d,$shop,$actor){$this->product($shop,(int)$d['product_id']);DB::table('ra_stock_thresholds')->updateOrInsert(['ra_branch_id'=>$d['branch_id'],'ra_product_id'=>$d['product_id']],['ra_shop_id'=>$shop,'minimum_quantity'=>$d['minimum_quantity'],'updated_at'=>now()]);$this->audit($shop,$actor,'stock.threshold.updated',$d);});return back()->with('message','Low-stock threshold saved.');}
 public function countCreate(Request $r){[$shop,$bs,$actor]=$this->context($r);$d=$r->validate(['branch_id'=>'required|integer','product_id'=>'required|integer','counted_quantity'=>'required|integer|between:0,1000000','reason'=>'nullable|string|max:250']);$this->branch($bs,(int)$d['branch_id']);DB::transaction(function()use($shop,$actor,$d){$p=$this->product($shop,(int)$d['product_id']);abort_if($p->serialized,422,'Serialized products require serial-by-serial reconciliation; manual count posting is blocked.');$s=$this->stock($shop,(int)$d['branch_id'],(int)$p->id);$id=DB::table('ra_stock_counts')->insertGetId(['ra_shop_id'=>$shop,'ra_branch_id'=>$d['branch_id'],'ra_product_id'=>$p->id,'created_by'=>$actor,'expected_quantity'=>$s->quantity,'counted_quantity'=>$d['counted_quantity'],'variance'=>$d['counted_quantity']-$s->quantity,'status'=>'draft','reason'=>$d['reason']??null,'created_at'=>now(),'updated_at'=>now()]);$this->audit($shop,$actor,'stock.count.created',['count_id'=>$id]);});return back()->with('message','Count draft saved. Review before posting.');}
 public function countPost(Request $r,int $id){[$shop,$bs,$actor]=$this->context($r);DB::transaction(function()use($shop,$bs,$actor,$id){$c=DB::table('ra_stock_counts')->where('id',$id)->where('ra_shop_id',$shop)->lockForUpdate()->first();abort_unless($c,404);$this->branch($bs,(int)$c->ra_branch_id);abort_unless($c->status==='draft',409,'Already posted');$p=$this->product($shop,(int)$c->ra_product_id);abort_if($p->serialized,422);$s=$this->stock($shop,(int)$c->ra_branch_id,(int)$c->ra_product_id);abort_unless((int)$s->quantity===(int)$c->expected_quantity,409,'Stock changed since count. Create a fresh count.');$delta=(int)$c->counted_quantity-(int)$s->quantity;
if($delta<0){
 $held=(int)$this->reservedStock($shop,(int)$c->ra_branch_id,(int)$c->ra_product_id)->sum('quantity')+\App\Support\RaStockRequestHolds::held($shop,(int)$c->ra_branch_id,(int)$c->ra_product_id);
 abort_unless((int)$c->counted_quantity >= $held,422,'Cannot reduce stock below the quantity reserved for an online order.');
}
DB::table('ra_stocks')->where('id',$s->id)->update(['quantity'=>$c->counted_quantity,'updated_at'=>now()]);if($delta)$this->move($shop,$c->ra_branch_id,$c->ra_product_id,$actor,$delta,'stock_count');DB::table('ra_stock_counts')->where('id',$id)->update(['status'=>'posted','variance'=>$delta,'posted_at'=>now(),'updated_at'=>now()]);$this->audit($shop,$actor,'stock.count.posted',['count_id'=>$id,'delta'=>$delta]);},3);return back()->with('message','Stock count posted.');}
 public function transferCreate(Request $r){[$shop,$bs,$actor]=$this->context($r);$d=$r->validate(['source_branch_id'=>'required|integer','destination_branch_id'=>'required|integer|different:source_branch_id','product_id'=>'required|integer','quantity'=>'required|integer|between:1,100000','serials'=>'nullable|string|max:30000']);$this->branch($bs,(int)$d['source_branch_id']);$this->branch($bs,(int)$d['destination_branch_id']);DB::transaction(function()use($shop,$actor,$d){$p=$this->product($shop,(int)$d['product_id']);$serials=array_values(array_filter(array_map('trim',preg_split('/\r?\n/',(string)($d['serials']??'')))));if($p->serialized){if(count($serials)!==(int)$d['quantity']||count(array_unique($serials))!==count($serials))throw ValidationException::withMessages(['serials'=>'Provide one unique serial per unit, one per line.']);}elseif(count($serials))throw ValidationException::withMessages(['serials'=>'Serials are only for serialized products.']);DB::table('ra_stock_transfers')->insert(['ra_shop_id'=>$shop,'source_branch_id'=>$d['source_branch_id'],'destination_branch_id'=>$d['destination_branch_id'],'ra_product_id'=>$p->id,'created_by'=>$actor,'quantity'=>$d['quantity'],'serials_json'=>$p->serialized?json_encode($serials):null,'status'=>'draft','created_at'=>now(),'updated_at'=>now()]);$this->audit($shop,$actor,'stock.transfer.created',['product_id'=>$p->id,'quantity'=>$d['quantity']]);});return back()->with('message','Transfer draft created.');}
 public function transferDispatch(Request $r,int $id){[$shop,$bs,$actor]=$this->context($r);DB::transaction(function()use($shop,$bs,$actor,$id){$t=DB::table('ra_stock_transfers')->where('id',$id)->where('ra_shop_id',$shop)->lockForUpdate()->first();abort_unless($t,404);$this->branch($bs,(int)$t->source_branch_id);abort_unless($t->status==='draft',409,'Transfer already dispatched');$p=$this->product($shop,(int)$t->ra_product_id);$s=$this->stock($shop,(int)$t->source_branch_id,(int)$p->id);abort_unless($s->quantity >= $t->quantity,422,'Insufficient source stock');
$held=(int)$this->reservedStock($shop,(int)$t->source_branch_id,(int)$p->id)->sum('quantity')+\App\Support\RaStockRequestHolds::held($shop,(int)$t->source_branch_id,(int)$p->id);
abort_unless((int)$s->quantity-$held >= (int)$t->quantity,422,'Cannot transfer stock reserved for an online order.');
if($p->serialized){$serials=json_decode($t->serials_json,true)?:[];abort_unless(count($serials)===$t->quantity,422);foreach($serials as $serial){$unit=DB::table('ra_serial_units')->where('ra_shop_id',$shop)->where('ra_branch_id',$t->source_branch_id)->where('ra_product_id',$p->id)->where('serial',$serial)->where('status','in_stock')->lockForUpdate()->first();abort_unless($unit,422,'Serial unavailable');
abort_unless(!$this->reservedStock($shop,(int)$t->source_branch_id,(int)$p->id)->where('serial',$serial)->exists(),422,'This IMEI/serial is reserved for an online order.');
DB::table('ra_serial_units')->where('id',$unit->id)->update(['status'=>'in_transit','updated_at'=>now()]);}}DB::table('ra_stocks')->where('id',$s->id)->decrement('quantity',$t->quantity,['updated_at'=>now()]);$this->move($shop,$t->source_branch_id,$p->id,$actor,-$t->quantity,'transfer_out');DB::table('ra_stock_transfers')->where('id',$id)->update(['status'=>'in_transit','dispatched_at'=>now(),'updated_at'=>now()]);$this->audit($shop,$actor,'stock.transfer.dispatched',['transfer_id'=>$id]);},3);return back()->with('message','Transfer dispatched. Await destination receipt.');}
 public function transferReceive(Request $r,int $id){[$shop,$bs,$actor]=$this->context($r);DB::transaction(function()use($shop,$bs,$actor,$id){$t=DB::table('ra_stock_transfers')->where('id',$id)->where('ra_shop_id',$shop)->lockForUpdate()->first();abort_unless($t,404);$this->branch($bs,(int)$t->destination_branch_id);abort_unless($t->status==='in_transit',409,'Transfer not awaiting receipt');$p=$this->product($shop,(int)$t->ra_product_id);$s=$this->stock($shop,(int)$t->destination_branch_id,(int)$p->id);if($p->serialized){$serials=json_decode((string)$t->serials_json,true);abort_unless(is_array($serials) && count($serials)===(int)$t->quantity && count(array_unique($serials))===count($serials),409,'Serialized transfer manifest mismatch');foreach($serials as $serial){abort_unless(is_string($serial) && trim($serial)!=='',409,'Invalid transfer serial');$unit=DB::table('ra_serial_units')->where('ra_shop_id',$shop)->where('ra_branch_id',$t->source_branch_id)->where('ra_product_id',$p->id)->where('serial',$serial)->where('status','in_transit')->lockForUpdate()->first();abort_unless($unit,422,'Serial in transit missing');DB::table('ra_serial_units')->where('id',$unit->id)->update(['ra_branch_id'=>$t->destination_branch_id,'status'=>'in_stock','updated_at'=>now()]);}}DB::table('ra_stocks')->where('id',$s->id)->increment('quantity',$t->quantity,['updated_at'=>now()]);$this->move($shop,$t->destination_branch_id,$p->id,$actor,$t->quantity,'transfer_in');DB::table('ra_stock_transfers')->where('id',$id)->update(['status'=>'received','received_at'=>now(),'updated_at'=>now()]);$this->audit($shop,$actor,'stock.transfer.received',['transfer_id'=>$id]);},3);return back()->with('message','Transfer received into destination stock.');}
}
