<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RaRepairPartsInvoiceController extends Controller
{
    private function repair(Request $request, int $id, bool $write = false)
    {
        $u=$request->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status==='active' && !$u->trashed(),403);
        $roles=$write ? ['owner','manager'] : ['owner','manager','cashier','technician'];
        abort_unless(in_array($u->ra_role,$roles,true),403);
        abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
        $r=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$u->ra_shop_id)->first();
        abort_unless($r,404);
        $b=DB::table('ra_branches')->where('id',$r->ra_branch_id)->where('ra_shop_id',$u->ra_shop_id)->where('is_active',1)->first();
        abort_unless($b,403);
        if($u->ra_role!=='owner') {
            abort_unless(DB::table('ra_branch_user')->where('ra_shop_id',$u->ra_shop_id)->where('ra_branch_id',$b->id)->where('user_id',$u->id)->exists(),403);
        }
        if($u->ra_role==='technician') abort_unless((int)$r->assigned_to===(int)$u->id,403);
        return $r;
    }
    public function show(Request $request,int $id)
    {
        $r=$this->repair($request,$id);
        $parts=DB::table('ra_repair_parts as x')->join('ra_products as p','p.id','=','x.ra_product_id')
            ->where('x.ra_repair_id',$id)->where('x.ra_shop_id',$r->ra_shop_id)->select('x.*','p.name as product_name','p.sku')->orderByDesc('x.id')->get();
        $products=DB::table('ra_products as p')->join('ra_stocks as s','s.ra_product_id','=','p.id')
            ->where('p.ra_shop_id',$r->ra_shop_id)->where('s.ra_shop_id',$r->ra_shop_id)->where('s.ra_branch_id',$r->ra_branch_id)
            ->where('p.serialized',0)->where('p.is_active',1)->where('s.quantity','>',0)
            ->select('p.id','p.name','p.sku','s.quantity')->orderBy('p.name')->get();
        $customer=DB::table('ra_customers')->where('ra_shop_id',$r->ra_shop_id)->where('id',$r->ra_customer_id)->first();
        $branch=DB::table('ra_branches')->where('ra_shop_id',$r->ra_shop_id)->where('id',$r->ra_branch_id)->first();
        return view('ra.operations.repair_parts_invoice',compact('r','parts','products','customer','branch')+['canIssue'=>in_array($request->user()->ra_role,['owner','manager'],true)]);
    }
    public function issue(Request $request,int $id)
    {
        $r=$this->repair($request,$id,true);
        $v=$request->validate(['product_id'=>['required','integer','min:1'],'quantity'=>['required','integer','min:1','max:10000'],'request_key'=>['required','string','min:12','max:100']]);
        DB::transaction(function()use($request,$id,$r,$v){
            $repair=DB::table('ra_repairs')->where('id',$id)->where('ra_shop_id',$r->ra_shop_id)->lockForUpdate()->first();
            if(in_array($repair->status,['cancelled','collected','completed'],true))throw ValidationException::withMessages(['quantity'=>'Closed or cancelled repair cannot consume new parts.']);
            if(DB::table('ra_repair_parts')->where('ra_shop_id',$r->ra_shop_id)->where('request_key',$v['request_key'])->exists()) return;
            $p=DB::table('ra_products')->where('id',$v['product_id'])->where('ra_shop_id',$r->ra_shop_id)->where('is_active',1)->lockForUpdate()->first();
            if(!$p || $p->serialized)throw ValidationException::withMessages(['product_id'=>'Only active non-serialized products can be used in this form.']);
            $stock=DB::table('ra_stocks')->where('ra_shop_id',$r->ra_shop_id)->where('ra_branch_id',$r->ra_branch_id)->where('ra_product_id',$p->id)->lockForUpdate()->first();
            if(!$stock || (int)$stock->quantity < (int)$v['quantity']) throw ValidationException::withMessages(['quantity'=>'Not enough stock in this repair branch.']);
            $affected=DB::table('ra_stocks')->where('id',$stock->id)->where('quantity','>=',$v['quantity'])->decrement('quantity',(int)$v['quantity']);
            if($affected!==1)throw ValidationException::withMessages(['quantity'=>'Stock changed; retry after refreshing.']);
            $movementId=DB::table('ra_stock_movements')->insertGetId(['ra_shop_id'=>$r->ra_shop_id,'ra_branch_id'=>$r->ra_branch_id,'ra_product_id'=>$p->id,'user_id'=>$request->user()->id,'ra_sale_id'=>null,'quantity_change'=>-(int)$v['quantity'],'reason'=>'repair_part_used','serial'=>null,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('ra_repair_parts')->insert(['ra_shop_id'=>$r->ra_shop_id,'ra_branch_id'=>$r->ra_branch_id,'ra_repair_id'=>$id,'ra_product_id'=>$p->id,'quantity'=>(int)$v['quantity'],'unit_cost_pence'=>$p->cost_pence,'movement_id'=>$movementId,'request_key'=>$v['request_key'],'user_id'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            DB::table('ra_repair_events')->insert(['ra_repair_id'=>$id,'user_id'=>$request->user()->id,'old_status'=>$repair->status,'new_status'=>$repair->status,'note'=>'Parts issued: '.$p->sku.' x '.$v['quantity'].' (stock movement #'.$movementId.')','created_at'=>now(),'updated_at'=>now()]);
        },3);
        return redirect()->route('ra.repair.parts_invoice',$id)->with('success','Parts issue recorded once. Branch stock and movement ledger updated.');
    }
}
