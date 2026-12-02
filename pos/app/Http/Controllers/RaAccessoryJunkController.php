<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RaAccessoryJunkController extends Controller
{
    private function shop(Request $r, bool $write = false, bool $owner = false): int
    {
        $u=$r->user();
        abort_unless($u && $u->ra_status==='active' && !$u->trashed() && $u->ra_shop_id,403);
        abort_unless(in_array($u->ra_role,$owner?['owner']:($write?['owner','manager']:['owner','manager','cashier','technician']),true),403);
        abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
        return (int)$u->ra_shop_id;
    }
    private function accessory(int $shop,int $id, bool $lock = false): object
    {
        $q=DB::table('ra_products as p')->join('ra_catalog_product_details as d', function ($j) {
            $j->on('d.product_id','=','p.id')->on('d.ra_shop_id','=','p.ra_shop_id');
        })->where('p.ra_shop_id',$shop)->where('d.channel','accessories')->where('p.id',$id)
        ->select('p.id','p.name','p.sku','p.is_active');
        if($lock)$q->lockForUpdate();
        $row=$q->first(); abort_unless($row,404); return $row;
    }
    public function index(Request $r)
    {
        $shop=$this->shop($r);
        $products=DB::table('ra_products as p')->join('ra_catalog_product_details as d',function($j){
            $j->on('d.product_id','=','p.id')->on('d.ra_shop_id','=','p.ra_shop_id');
        })->leftJoin('ra_accessory_junk as j',function($join){
            $join->on('j.product_id','=','p.id')->on('j.ra_shop_id','=','p.ra_shop_id');
        })->where('p.ra_shop_id',$shop)->where('d.channel','accessories')
        ->select('p.id','p.name','p.sku','p.is_active','j.id as junk_id','j.junked_at','j.was_active')
        ->orderByDesc('p.id')->limit(300)->get();
        return view('ra.catalog.accessory_junk',[
            'products'=>$products,
            'canEdit'=>in_array($r->user()->ra_role,['owner','manager'],true),
            'canPurge'=>$r->user()->ra_role==='owner',
        ]);
    }
    public function junk(Request $r,int $id)
    {
        $shop=$this->shop($r,true);
        DB::transaction(function()use($shop,$id,$r){
            $p=$this->accessory($shop,$id,true);
            $existing=DB::table('ra_accessory_junk')->where('ra_shop_id',$shop)->where('product_id',$id)->first();
            if(!$existing) DB::table('ra_accessory_junk')->insert([
                'ra_shop_id'=>$shop,'product_id'=>$id,'was_active'=>(int)$p->is_active,
                'junked_by'=>$r->user()->id,'junked_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$id)
                ->update(['is_active'=>0,'publish_website'=>0,'updated_at'=>now()]);
        },3);
        return redirect()->route('ra.accessory-junk.index')->with('message','Accessory moved to Junk.');
    }
    public function restore(Request $r,int $id)
    {
        $shop=$this->shop($r,true);
        DB::transaction(function()use($shop,$id){
            $this->accessory($shop,$id,true);
            $j=DB::table('ra_accessory_junk')->where('ra_shop_id',$shop)->where('product_id',$id)->lockForUpdate()->first();abort_unless($j,404);
            DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$id)
                ->update(['is_active'=>(int)$j->was_active,'publish_website'=>0,'updated_at'=>now()]);
            DB::table('ra_accessory_junk')->where('id',$j->id)->delete();
        },3);
        return redirect()->route('ra.accessory-junk.index')->with('message','Accessory restored.');
    }
    private function purgeBlock(int $shop,int $id): ?string
    {
        // Inspect all FK and conventional product references; do not rely on stock quantity alone.
        $fks=DB::select('SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=?',['ra_products']);
        $cols=DB::select('SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME IN (?,?)',['product_id','ra_product_id']);
        $references=[];
        foreach(array_merge($fks,$cols) as $row){
            $table=(string)$row->TABLE_NAME; $column=(string)$row->COLUMN_NAME;
            if($table==='ra_products') continue;
            // These accessory configuration rows will be explicitly deleted in the transaction.
            if($column==='product_id' && in_array($table,['ra_catalog_product_details','ra_accessory_model_links','ra_accessory_junk'],true))continue;
            if(!preg_match('/^[A-Za-z0-9_]+$/D',$table)||!preg_match('/^[A-Za-z0-9_]+$/D',$column))return 'Unsafe reference detected.';
            $references[$table.':'.$column]=[$table,$column];
        }
        foreach($references as [$table,$column]){
            if(DB::table($table)->where($column,$id)->exists())return 'Linked records in '.$table.' prevent permanent deletion.';
        }
        $p=DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$id)->first();
        if(!$p)return 'Product not found.';
        foreach(['stock','stock_qty','stock_quantity','quantity','qty','quantity_on_hand','on_hand','available_stock'] as $field){
            if(property_exists($p,$field)&&(float)$p->$field!==0.0)return 'Product has stock.';
        }
        return null;
    }
    public function permanent(Request $r,int $id)
    {
        $shop=$this->shop($r,true,true);
        DB::transaction(function()use($shop,$id){
            $this->accessory($shop,$id,true);
            $j=DB::table('ra_accessory_junk')->where('ra_shop_id',$shop)->where('product_id',$id)->lockForUpdate()->first();
            abort_unless($j,404,'Move accessory to Junk first.');
            $reason=$this->purgeBlock($shop,$id);
            if($reason) throw ValidationException::withMessages(['delete'=>$reason]);
            DB::table('ra_accessory_model_links')->where('ra_shop_id',$shop)->where('product_id',$id)->delete();
            DB::table('ra_catalog_product_details')->where('ra_shop_id',$shop)->where('product_id',$id)->where('channel','accessories')->delete();
            DB::table('ra_accessory_junk')->where('id',$j->id)->delete();
            DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$id)->delete();
        },3);
        return redirect()->route('ra.accessory-junk.index')->with('message','Unused accessory permanently deleted. Device models preserved.');
    }
}
