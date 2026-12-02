<?php
namespace App\Http\Controllers;
use App\Models\RaShop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\UniqueConstraintViolationException;

/** W49: manual pre-GRN linkage only. Does NOT call goods receiving or update POS stock. */
class RaWholesaleGrnHandoffController extends Controller {
 private function role(Request $r,string $role):?int {
  $u=$r->user();abort_unless($u&&$u->ra_role===$role&&$u->ra_status==='active'&&!$u->trashed(),403);
  if($role==='super_admin') return null;
  abort_unless($u->ra_shop_id&&RaShop::whereKey($u->ra_shop_id)->where('status','approved')->exists(),403);
  return (int)$u->ra_shop_id;
 }
 private function ready():void {foreach(['ra_wholesale_grn_links','ra_wholesale_grn_link_events','ra_wholesale_intake_inspections','ra_wholesale_intake_drafts','ra_purchase_orders','ra_purchase_order_lines','ra_products','ra_po_suppliers','ra_goods_receipts'] as $t)abort_unless(Schema::hasTable($t),503);}
 private function query(?int $shop){
  $q=DB::table('ra_wholesale_intake_inspections as i')
   ->join('ra_wholesale_intake_drafts as d','d.id','=','i.intake_draft_id')
   ->join('ra_wholesale_order_requests as o','o.id','=','i.order_request_id')
   ->join('ra_shops as sup','sup.id','=','i.supplier_shop_id')
   ->leftJoin('ra_wholesale_grn_links as l','l.inspection_id','=','i.id')
   ->leftJoin('ra_purchase_orders as po','po.id','=','l.po_id')
   ->where('i.status','count_matched')->where('i.condition','good')
   ->where('o.status','accepted')->where('d.status','draft')
   ->whereColumn('d.buyer_shop_id','i.buyer_shop_id')->whereColumn('o.buyer_shop_id','i.buyer_shop_id')
   ->whereColumn('o.supplier_shop_id','i.supplier_shop_id')->whereColumn('d.order_request_id','i.order_request_id')
   ->select('i.id as inspection_id','i.intake_draft_id','i.order_request_id','i.buyer_shop_id','i.supplier_shop_id','i.counted_quantity','i.expected_quantity','d.supplier_sku','sup.name as wholesale_supplier','l.id as link_id','l.status as link_status','l.po_id','l.po_line_id','po.reference as po_reference');
  if($shop!==null)$q->where('i.buyer_shop_id',$shop);else $q->whereNotNull('l.id');return $q;
 }
 private function candidates(object $i):array {
  // Exact PO/line quantity and local SKU, submitted PO, same buyer shop, supplier name and no prior goods receipt.
  // This is a matching aid, not proof of purchase or physical delivery.
  $rows=DB::table('ra_purchase_orders as po')->join('ra_purchase_order_lines as pl','pl.ra_purchase_order_id','=','po.id')
   ->join('ra_po_suppliers as ps','ps.id','=','po.ra_po_supplier_id')
   ->join('ra_products as prod','prod.id','=','pl.ra_product_id')
   ->join('ra_branches as br','br.id','=','po.ra_branch_id')
   ->where('po.ra_shop_id',$i->buyer_shop_id)->where('ps.ra_shop_id',$i->buyer_shop_id)
   ->where('prod.ra_shop_id',$i->buyer_shop_id)->where('br.ra_shop_id',$i->buyer_shop_id)->where('br.is_active',true)
   ->where('prod.is_active',true)->where('po.status','submitted')->where('pl.quantity',$i->counted_quantity)
   ->where('pl.sku',$i->supplier_sku)
   ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('ra_goods_receipts as gr')->whereColumn('gr.ra_purchase_order_line_id','pl.id')->whereColumn('gr.ra_shop_id','po.ra_shop_id'))
   ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('ra_wholesale_grn_links as l')->whereColumn('l.po_line_id','pl.id'))
   ->select('po.id as po_id','po.reference','pl.id as line_id','pl.quantity','pl.sku','po.ra_branch_id','prod.serialized','ps.name as po_supplier')
   ->orderByDesc('po.id')->limit(150)->get();
  return $rows->filter(fn($row)=>mb_strtolower(trim($row->po_supplier))===mb_strtolower(trim($i->wholesale_supplier)))->values()->all();
 }
 public function buyerIndex(Request $r){$shop=$this->role($r,'owner');$this->ready();$rows=$this->query($shop)->orderByDesc('i.id')->limit(100)->get();$candidates=[];foreach($rows as $i)if(!$i->link_id)$candidates[$i->inspection_id]=$this->candidates($i);return view('ra.wholesale.w49-buyer',compact('rows','candidates'));}
 public function adminIndex(Request $r){$this->role($r,'super_admin');$this->ready();$rows=$this->query(null)->orderByDesc('l.id')->limit(100)->get();$events=DB::table('ra_wholesale_grn_link_events')->orderByDesc('id')->limit(50)->get();return view('ra.wholesale.w49-admin',compact('rows','events'));}
 public function store(Request $r,int $inspectionId){$shop=$this->role($r,'owner');$this->ready();$d=$r->validate(['po_line_id'=>['required','integer'],'link_note'=>['required','string','min:12','max:1000']]);
  $result=DB::transaction(function()use($r,$shop,$inspectionId,$d){
   $i=$this->query($shop)->where('i.id',$inspectionId)->lockForUpdate()->first();if(!$i||$i->link_id)return 'unavailable';
   $candidate=collect($this->candidates($i))->first(fn($p)=>(int)$p->line_id===(int)$d['po_line_id']);if(!$candidate)return 'invalid';
   // PO remains submitted; no stock posted. Both one-inspection and one-PO-line uniqueness are DB enforced.
   try{$id=DB::table('ra_wholesale_grn_links')->insertGetId(['inspection_id'=>$inspectionId,'intake_draft_id'=>$i->intake_draft_id,'buyer_shop_id'=>$shop,'po_id'=>$candidate->po_id,'po_line_id'=>$candidate->line_id,'ra_product_id'=>DB::table('ra_purchase_order_lines')->where('id',$candidate->line_id)->value('ra_product_id'),'branch_id'=>$candidate->ra_branch_id,'expected_quantity'=>$i->counted_quantity,'status'=>'linked_for_manual_grn','link_note'=>$d['link_note'],'linked_by'=>$r->user()->id,'created_at'=>now(),'updated_at'=>now()]);}catch(UniqueConstraintViolationException $e){return 'duplicate';}
   DB::table('ra_wholesale_grn_link_events')->insert(['link_id'=>$id,'action'=>'manual_po_line_linked','user_id'=>$r->user()->id,'note'=>$d['link_note'],'created_at'=>now()]);return 'linked';
  },3);
  return redirect()->route('ra.wholesale.grnlink.buyer')->with($result==='linked'?'success':'error',match($result){'linked'=>'Inspection linked to submitted PO line for separate MANUAL goods receipt. NO stock change.','duplicate'=>'This inspection or PO line already has a link.','unavailable'=>'Inspection unavailable or already linked.',default=>'Selected PO line does not match required supplier, SKU, count, and shop.'});
 }
}
