<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class RaAccessoryManageController extends Controller
{
    private function shop(Request $r, bool $write = false): int {
        $u=$r->user();
        abort_unless($u && $u->ra_status==='active' && !$u->trashed() && $u->ra_shop_id,403);
        abort_unless(in_array($u->ra_role,$write?['owner','manager']:['owner','manager','cashier','technician'],true),403);
        abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
        return (int)$u->ra_shop_id;
    }
    private function record(int $shop,int $id): object {
        $p=DB::table('ra_products as p')->join('ra_catalog_product_details as d',function($j){
            $j->on('p.id','=','d.product_id')->on('p.ra_shop_id','=','d.ra_shop_id');
        })->where('p.ra_shop_id',$shop)->where('p.id',$id)->where('d.channel','accessories')
          ->select('p.*','d.category_id','d.brand as detail_brand','d.accessory_type','d.compatibility','d.connector','d.wattage','d.extra_specs')->first();
        abort_unless($p,404);return $p;
    }
    private function checkNotJunk(int $shop,int $id): void {
        // Existing 1.9.5G migration is optional in staging; don't reactivate through this form if installed.
        if(\Illuminate\Support\Facades\Schema::hasTable('ra_accessory_junk'))
            abort_if(DB::table('ra_accessory_junk')->where('ra_shop_id',$shop)->where('product_id',$id)->exists(),409,'Restore this item from Junk before editing.');
    }
    public function index(Request $r){
        $shop=$this->shop($r);
        $q=DB::table('ra_products as p')->join('ra_catalog_product_details as d',function($j){$j->on('p.id','=','d.product_id')->on('p.ra_shop_id','=','d.ra_shop_id');})
          ->where('p.ra_shop_id',$shop)->where('d.channel','accessories');
        if($s=trim((string)$r->query('q',''))) $q->where(fn($w)=>$w->where('p.name','like','%'.$s.'%')->orWhere('p.sku','like','%'.$s.'%'));
        $products=$q->select('p.*','d.category_id','d.brand as detail_brand','d.accessory_type','d.compatibility','d.connector','d.wattage','d.extra_specs')
          ->orderByDesc('p.id')->paginate(30)->withQueryString();
        $categories=DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('active',1)->whereNotIn('id',DB::table('ra_category_junk')->where('ra_shop_id',$shop)->select('category_id'))->orderBy('name')->get();
        $models=DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->orderByRaw(\App\Support\RaBrandOrder::sql('brand'))->orderBy('brand')->orderBy('model')->get();
        $links=DB::table('ra_accessory_model_links')->where('ra_shop_id',$shop)->whereIn('product_id',$products->pluck('id'))->get()->groupBy('product_id');
        $images=DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->where('entity_type','accessory')->whereIn('entity_id',$products->pluck('id'))->get()->keyBy('entity_id');
        $junkIds=\Illuminate\Support\Facades\Schema::hasTable('ra_accessory_junk') ? DB::table('ra_accessory_junk')->where('ra_shop_id',$shop)->pluck('product_id')->all() : [];
        return view('ra.catalog.accessories_manage',compact('products','categories','models','links','images','junkIds')+['canEdit'=>in_array($r->user()->ra_role,['owner','manager'],true)]);
    }
    private function validated(Request $r,int $shop,?int $id=null):array {
        $d=$r->validate([
          'category_id'=>'required|integer','name'=>'required|string|max:180','sku'=>'required|string|max:100',
          'brand'=>'nullable|string|max:100','accessory_type'=>'nullable|string|max:80','barcode'=>'nullable|string|max:120',
          'connector'=>'nullable|string|max:80','wattage'=>'nullable|string|max:40','compatibility'=>'nullable|string|max:180',
          'extra_specs'=>'nullable|string|max:2000','price'=>'required|numeric|min:0|max:1000000','cost'=>'required|numeric|min:0|max:1000000',
          'vat_bps'=>'required|in:0,500,2000','is_active'=>'nullable|boolean','image'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:3072',
          'device_ids'=>'nullable|array','device_ids.*'=>'integer|distinct'
        ]);
        $cat=DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('id',$d['category_id'])->first();
        if($cat && (!$cat->active || DB::table('ra_category_junk')->where('ra_shop_id',$shop)->where('category_id',$cat->id)->exists()))throw ValidationException::withMessages(['category_id'=>'Restore this category before selecting it.']);
        if(!$cat)throw ValidationException::withMessages(['category_id'=>'Select an active shared category belonging to your shop.']);
        if(DB::table('ra_products')->where('ra_shop_id',$shop)->where('sku',trim($d['sku']))->when($id,fn($q)=>$q->where('id','!=',$id))->exists())throw ValidationException::withMessages(['sku'=>'This SKU is already in use.']);
        $ids=array_map('intval',$d['device_ids']??[]);
        if($ids && DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->whereIn('id',$ids)->count()!==count($ids))throw ValidationException::withMessages(['device_ids'=>'Selected device model is unavailable.']);
        if(trim($d['extra_specs']??'')!==''){
            $obj=json_decode($d['extra_specs'],true);
            if(!is_array($obj)||array_is_list($obj))throw ValidationException::withMessages(['extra_specs'=>'Specifications must be a JSON object such as {"Bluetooth":"5.3"}.']);
            $d['extra_specs']=json_encode($obj);
        }else $d['extra_specs']=null;
        return [$d,$cat,$ids];
    }
    private function upload(Request $r,int $shop,int $id):void {
        if(!$r->hasFile('image'))return;
        $path=$r->file('image')->store("repair-access/catalogue/{$shop}/accessory",'public');
        if(!$path)throw ValidationException::withMessages(['image'=>'Image could not be stored.']);
        try{
            $old=DB::transaction(function()use($shop,$id,$path){
                $q=DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->where('entity_type','accessory')->where('entity_id',$id);
                $existing=(clone $q)->lockForUpdate()->first();
                if($existing)$q->update(['path'=>$path,'updated_at'=>now()]);
                else DB::table('ra_catalog_media')->insert(['ra_shop_id'=>$shop,'entity_type'=>'accessory','entity_id'=>$id,'path'=>$path,'created_at'=>now(),'updated_at'=>now()]);
                return $existing?->path;
            });
        }catch(\Throwable $e){Storage::disk('public')->delete($path);throw $e;}
        if($old && str_starts_with($old,"repair-access/catalogue/{$shop}/accessory/"))Storage::disk('public')->delete($old);
    }
    private function save(Request $r,?int $id=null){
        $shop=$this->shop($r,true);
        if($id){$this->record($shop,$id);$this->checkNotJunk($shop,$id);}
        [$d,$cat,$ids]=$this->validated($r,$shop,$id);
        $p=['name'=>trim($d['name']),'sku'=>trim($d['sku']),'category'=>$cat->name,'barcode'=>$d['barcode']??null,
            'price_pence'=>(int)round($d['price']*100),'cost_pence'=>(int)round($d['cost']*100),'vat_bps'=>(int)$d['vat_bps'],
            'serialized'=>0,'is_active'=>$r->boolean('is_active'),'updated_at'=>now()];
        $detail=['ra_shop_id'=>$shop,'channel'=>'accessories','category_id'=>$cat->id,'device_id'=>null,'brand'=>$d['brand']??null,
            'grade'=>null,'condition'=>null,'colour'=>null,'storage_gb'=>null,'memory_gb'=>null,
            'accessory_type'=>$d['accessory_type']??null,'compatibility'=>$d['compatibility']??null,'connector'=>$d['connector']??null,
            'wattage'=>$d['wattage']??null,'extra_specs'=>$d['extra_specs'],'updated_at'=>now()];
        $id=DB::transaction(function()use($shop,$id,$p,$detail,$ids){
            if($id){
                // Do not change serialized status for previously stocked products; accessories should remain non-serialised.
                $old=DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$id)->lockForUpdate()->first();
                if(\Illuminate\Support\Facades\Schema::hasTable('ra_accessory_junk') && DB::table('ra_accessory_junk')->where('ra_shop_id',$shop)->where('product_id',$id)->exists()) throw ValidationException::withMessages(['product'=>'Restore this accessory from Junk before editing.']);
                if($old->serialized)throw ValidationException::withMessages(['name'=>'Serial-tracked products must be edited in Inventory.']);
                DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$id)->update($p);
                DB::table('ra_catalog_product_details')->where('ra_shop_id',$shop)->where('product_id',$id)->update($detail);
            }else{
                $id=DB::table('ra_products')->insertGetId($p+['ra_shop_id'=>$shop,'publish_website'=>0,'created_at'=>now()]);
                DB::table('ra_catalog_product_details')->insert($detail+['product_id'=>$id,'created_at'=>now()]);
            }
            DB::table('ra_accessory_model_links')->where('ra_shop_id',$shop)->where('product_id',$id)->delete();
            foreach($ids as $deviceId)DB::table('ra_accessory_model_links')->insert(['ra_shop_id'=>$shop,'product_id'=>$id,'device_id'=>$deviceId,'created_at'=>now(),'updated_at'=>now()]);
            return $id;
        });
        $this->upload($r,$shop,$id);
        return redirect()->route('ra.accessory.manage')->with('message','Accessory saved. Manage quantities through Inventory.');
    }
    public function store(Request $r){return $this->save($r);}
    public function update(Request $r,int $id){return $this->save($r,$id);}
    public function image(Request $r,int $id){
        $shop=$this->shop($r);$this->record($shop,$id);
        $m=DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->where('entity_type','accessory')->where('entity_id',$id)->first();
        abort_unless($m && str_starts_with($m->path,"repair-access/catalogue/{$shop}/accessory/") && Storage::disk('public')->exists($m->path),404);
        return response()->file(Storage::disk('public')->path($m->path),['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
}
