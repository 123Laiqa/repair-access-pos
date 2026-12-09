<?php
namespace App\Http\Controllers;
use App\Models\{RaBranch,RaShop};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class RaGoodsReceivingController extends Controller {
 private function shop(Request $r): int {$u=$r->user();abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed() && in_array($u->ra_role,['owner','manager'],true),403);abort_unless(RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);return (int)$u->ra_shop_id;}
 private function branch(Request $r,int $shop,int $branch):void{$q=RaBranch::whereKey($branch)->where('ra_shop_id',$shop)->where('is_active',true);if($r->user()->ra_role!=='owner')$q->whereHas('employees',fn($q)=>$q->where('users.id',$r->user()->id)->where('ra_branch_user.ra_shop_id',$shop));abort_unless($q->exists(),403);}
 private function order(Request $r,int $shop,int $id){$o=DB::table('ra_purchase_orders')->where('id',$id)->where('ra_shop_id',$shop)->first();abort_unless($o,404);$this->branch($r,$shop,(int)$o->ra_branch_id);return $o;}
 public function show(Request $r,int $id){
  $shop=$this->shop($r);$o=$this->order($r,$shop,$id);
  $validator=validator($r->query(),['receipts_page'=>'nullable|integer|min:1|max:1000000']);
  if($validator->fails()){
   if($r->expectsJson())throw new ValidationException($validator);
   return redirect()->route('ra.grn.show',$id)->withErrors($validator);
  }
  $lines=DB::table('ra_purchase_order_lines as l')->join('ra_products as p','p.id','=','l.ra_product_id')->where('l.ra_purchase_order_id',$id)->where('p.ra_shop_id',$shop)->select('l.*','p.serialized')->get();
  $received=DB::table('ra_goods_receipts')->where('ra_shop_id',$shop)->where('ra_purchase_order_id',$id)->select('ra_purchase_order_line_id',DB::raw('SUM(quantity) as qty'))->groupBy('ra_purchase_order_line_id')->pluck('qty','ra_purchase_order_line_id');
  $receipts=DB::table('ra_goods_receipts')->where('ra_shop_id',$shop)->where('ra_purchase_order_id',$id)->orderByDesc('id')->paginate(50,['*'],'receipts_page');
  return view('ra.operations.goods_receiving',compact('o','lines','received','receipts'));
 }
 public function receive(Request $r,int $id){$shop=$this->shop($r);$d=$r->validate(['line_id'=>'required|integer','quantity'=>'required|integer|min:1|max:10000','serial'=>'nullable|string|max:120','idempotency_key'=>'required|string|size:36|regex:/^[a-f0-9-]{36}$/i']);$this->order($r,$shop,$id);$result=DB::transaction(function()use($r,$shop,$id,$d){$o=DB::table('ra_purchase_orders')->where('id',$id)->where('ra_shop_id',$shop)->lockForUpdate()->first();abort_unless($o,404);$this->branch($r,$shop,(int)$o->ra_branch_id);abort_unless($o->status==='submitted',422,'Only submitted orders can receive goods.');$prior=DB::table('ra_goods_receipts')->where('ra_shop_id',$shop)->where('idempotency_key',$d['idempotency_key'])->first();if($prior){abort_unless((int)$prior->ra_purchase_order_id===$id && (int)$prior->ra_purchase_order_line_id===(int)$d['line_id'] && (int)$prior->quantity===(int)$d['quantity'] && trim((string)($prior->serial??''))===trim((string)($d['serial']??'')),409,'Receipt key already used for different data (including serial).');return 'replayed';}
 $line=DB::table('ra_purchase_order_lines')->where('id',$d['line_id'])->where('ra_purchase_order_id',$id)->first();abort_unless($line,422,'Invalid purchase order line.');$p=DB::table('ra_products')->where('id',$line->ra_product_id)->where('ra_shop_id',$shop)->lockForUpdate()->first();abort_unless($p,422,'Product does not belong to shop.');$qty=(int)$d['quantity'];$received=(int)DB::table('ra_goods_receipts')->where('ra_shop_id',$shop)->where('ra_purchase_order_line_id',$line->id)->sum('quantity');if($received+$qty>(int)$line->quantity)throw ValidationException::withMessages(['quantity'=>'Quantity exceeds remaining purchase order quantity.']);$serial=trim((string)($d['serial']??''));if($p->serialized){if($qty!==1 || $serial==='')throw ValidationException::withMessages(['serial'=>'Serialized products: receive one unit at a time with unique IMEI/serial.']);if(DB::table('ra_serial_units')->where('ra_shop_id',$shop)->where('serial',$serial)->exists())throw ValidationException::withMessages(['serial'=>'Serial already exists in this shop.']);}else{if($serial!=='')throw ValidationException::withMessages(['serial'=>'Do not enter a serial for non-serialized products.']);}
 DB::table('ra_stocks')->insertOrIgnore(['ra_shop_id'=>$shop,'ra_branch_id'=>$o->ra_branch_id,'ra_product_id'=>$p->id,'quantity'=>0,'created_at'=>now(),'updated_at'=>now()]);$stock=DB::table('ra_stocks')->where('ra_shop_id',$shop)->where('ra_branch_id',$o->ra_branch_id)->where('ra_product_id',$p->id)->lockForUpdate()->first();abort_unless($stock && $stock->quantity+$qty<=4294967295,422,'Stock overflow.');if($p->serialized)DB::table('ra_serial_units')->insert(['ra_shop_id'=>$shop,'ra_branch_id'=>$o->ra_branch_id,'ra_product_id'=>$p->id,'serial'=>$serial,'status'=>'in_stock','created_at'=>now(),'updated_at'=>now()]);DB::table('ra_stocks')->where('id',$stock->id)->update(['quantity'=>$stock->quantity+$qty,'updated_at'=>now()]);$receipt=DB::table('ra_goods_receipts')->insertGetId(['ra_shop_id'=>$shop,'ra_branch_id'=>$o->ra_branch_id,'ra_purchase_order_id'=>$id,'ra_purchase_order_line_id'=>$line->id,'ra_product_id'=>$p->id,'received_by'=>$r->user()->id,'quantity'=>$qty,'serial'=>$serial?:null,'idempotency_key'=>$d['idempotency_key'],'created_at'=>now(),'updated_at'=>now()]);DB::table('ra_stock_movements')->insert(['ra_shop_id'=>$shop,'ra_branch_id'=>$o->ra_branch_id,'ra_product_id'=>$p->id,'user_id'=>$r->user()->id,'ra_sale_id'=>null,'quantity_change'=>$qty,'reason'=>'purchase','serial'=>$serial?:null,'created_at'=>now(),'updated_at'=>now()]);DB::table('ra_audit_logs')->insert(['ra_shop_id'=>$shop,'actor_id'=>$r->user()->id,'action'=>'po.goods_received','details'=>json_encode(['po_id'=>$id,'receipt_id'=>$receipt,'line_id'=>$line->id,'quantity'=>$qty,'branch_id'=>$o->ra_branch_id]),'created_at'=>now(),'updated_at'=>now()]);return 'created';},3);return redirect()->route('ra.grn.show',$id)->with('message',$result==='replayed'?'Receipt already processed. No duplicate stock added.':'Goods received. Stock and movement recorded.');}

 // 0104 bulk stock: check, then post, a pasted list of IMEIs for one tracked order line.
 private function bulkInput(Request $r,int $id): array {
  $d=$r->validate(['line_id'=>'required|integer|min:1','rows'=>'required|string|max:30000','batch_key'=>'sometimes|required|uuid']);
  $bulk=app(\App\Services\RaBulkReceiving::class);$rows=$bulk->parse($d['rows']);
  if(!$rows)throw ValidationException::withMessages(['rows'=>'Paste or scan at least one IMEI.']);
  if(count($rows)>\App\Services\RaBulkReceiving::MAX_ROWS)throw ValidationException::withMessages(['rows'=>'Receive up to '.\App\Services\RaBulkReceiving::MAX_ROWS.' devices at a time.']);
  return [$d,$rows,$bulk];
 }
 private function lineFor(int $shop,int $id,int $lineId,bool $lock=false): array {
  $line=DB::table('ra_purchase_order_lines')->where('id',$lineId)->where('ra_purchase_order_id',$id)->first();
  if(!$line)throw ValidationException::withMessages(['line_id'=>'Invalid purchase order line.']);
  $q=DB::table('ra_products')->where('id',$line->ra_product_id)->where('ra_shop_id',$shop);if($lock)$q->lockForUpdate();$p=$q->first();
  abort_unless($p,422,'Product does not belong to shop.');
  $done=(int)DB::table('ra_goods_receipts')->where('ra_shop_id',$shop)->where('ra_purchase_order_line_id',$line->id)->sum('quantity');
  return [$line,$p,max(0,(int)$line->quantity-$done)];
 }
 public function bulkCheck(Request $r,int $id){
  $shop=$this->shop($r);$o=$this->order($r,$shop,$id);[$d,$rows,$bulk]=$this->bulkInput($r,$id);
  [$line,$p,$remaining]=$this->lineFor($shop,$id,(int)$d['line_id']);
  $result=$bulk->check($shop,$line,$p,$rows,$remaining)+['remaining'=>$remaining,'order_open'=>$o->status==='submitted'];
  return response()->json($result)->header('Cache-Control','private, no-store');
 }
 public function bulkReceive(Request $r,int $id){
  $shop=$this->shop($r);$this->order($r,$shop,$id);[$d,$rows,$bulk]=$this->bulkInput($r,$id);
  if(empty($d['batch_key']))throw ValidationException::withMessages(['batch_key'=>'Refresh the page and try again.']);
  $batch=strtolower($d['batch_key']);
  try{
  $result=DB::transaction(function()use($r,$shop,$id,$d,$rows,$bulk,$batch){
   $o=DB::table('ra_purchase_orders')->where('id',$id)->where('ra_shop_id',$shop)->lockForUpdate()->first();abort_unless($o,404);
   $this->branch($r,$shop,(int)$o->ra_branch_id);
   $prior=DB::table('ra_goods_receipts')->where('ra_shop_id',$shop)->where('batch_key',$batch)->orderBy('id')->get();
   if($prior->isNotEmpty()){
    $same=$prior->count()===count($rows) && (int)$prior[0]->ra_purchase_order_id===$id && (int)$prior[0]->ra_purchase_order_line_id===(int)$d['line_id']
     && $prior->pluck('serial')->map(fn($s)=>(string)$s)->all()===array_column($rows,'serial');
    abort_unless($same,409,'This delivery batch was already used for different devices. Refresh the page.');
    return ['replayed'=>true,'count'=>$prior->count()];
   }
   abort_unless($o->status==='submitted',422,'Only submitted orders can receive goods.');
   [$line,$p,$remaining]=$this->lineFor($shop,$id,(int)$d['line_id'],true);
   $check=$bulk->check($shop,$line,$p,$rows,$remaining);
   if($check['problems']>0) throw new \App\Exceptions\RaBulkReceivingRejected($check);
   DB::table('ra_stocks')->insertOrIgnore(['ra_shop_id'=>$shop,'ra_branch_id'=>$o->ra_branch_id,'ra_product_id'=>$p->id,'quantity'=>0,'created_at'=>now(),'updated_at'=>now()]);
   $stock=DB::table('ra_stocks')->where('ra_shop_id',$shop)->where('ra_branch_id',$o->ra_branch_id)->where('ra_product_id',$p->id)->lockForUpdate()->first();
   $n=count($check['rows']);abort_unless($stock && $stock->quantity+$n<=4294967295,422,'Stock overflow.');
   foreach($check['rows'] as $i=>$row){
    DB::table('ra_serial_units')->insert(['ra_shop_id'=>$shop,'ra_branch_id'=>$o->ra_branch_id,'ra_product_id'=>$p->id,'serial'=>$row['serial'],'status'=>'in_stock',
     'box_number'=>$row['box_number'],'row_number'=>$row['row_number'],'created_at'=>now(),'updated_at'=>now()]);
    DB::table('ra_goods_receipts')->insert(['ra_shop_id'=>$shop,'ra_branch_id'=>$o->ra_branch_id,'ra_purchase_order_id'=>$id,'ra_purchase_order_line_id'=>$line->id,'ra_product_id'=>$p->id,
     'received_by'=>$r->user()->id,'quantity'=>1,'serial'=>$row['serial'],'unit_cost_pence'=>$row['unit_cost_pence'],'batch_key'=>$batch,
     'idempotency_key'=>\App\Services\RaBulkReceiving::rowKey($batch,$i),'created_at'=>now(),'updated_at'=>now()]);
    DB::table('ra_stock_movements')->insert(['ra_shop_id'=>$shop,'ra_branch_id'=>$o->ra_branch_id,'ra_product_id'=>$p->id,'user_id'=>$r->user()->id,'ra_sale_id'=>null,
     'quantity_change'=>1,'reason'=>'purchase','serial'=>$row['serial'],'created_at'=>now(),'updated_at'=>now()]);
   }
   DB::table('ra_stocks')->where('id',$stock->id)->update(['quantity'=>$stock->quantity+$n,'updated_at'=>now()]);
   DB::table('ra_audit_logs')->insert(['ra_shop_id'=>$shop,'actor_id'=>$r->user()->id,'action'=>'po.goods_received_bulk','details'=>json_encode(['po_id'=>$id,'line_id'=>$line->id,'devices'=>$n,'batch_key'=>$batch,'branch_id'=>$o->ra_branch_id]),'created_at'=>now(),'updated_at'=>now()]);
   return ['replayed'=>false,'count'=>$n];
  },3);
  }catch(\App\Exceptions\RaBulkReceivingRejected $e){
   if($r->expectsJson())return response()->json(['message'=>'Nothing was received. Fix the rows marked below and check again.']+$e->check,422);
   return redirect()->route('ra.grn.show',$id)->withInput()->with('bulk_check',$e->check+['line_id'=>(int)$d['line_id']])->withErrors(['rows'=>'Nothing was received. Fix the rows marked below and check again.']);
  }
  $msg=$result['replayed']?'This delivery batch was already received. No duplicate stock added.':$result['count'].' '.($result['count']===1?'device':'devices').' received. Stock and movements recorded.';
  if($r->expectsJson())return response()->json(['message'=>$msg]+$result);
  return redirect()->route('ra.grn.show',$id)->with('message',$msg);
 }
}
