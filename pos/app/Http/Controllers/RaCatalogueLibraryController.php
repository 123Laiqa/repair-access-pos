<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RaCatalogueLibraryController extends Controller {
 private function shop(Request $r,bool $write=false):int {
  $u=$r->user();abort_unless($u&&$u->ra_status==='active'&&!$u->trashed()&&$u->ra_shop_id,403);
  abort_unless(in_array($u->ra_role,$write?['owner','manager']:['owner','manager','cashier','technician'],true),403);
  abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
  return (int)$u->ra_shop_id;
 }
 private function row(string $table,int $shop,int $id):object { $row=DB::table($table)->where('ra_shop_id',$shop)->where('id',$id)->first();abort_unless($row,404);return $row; }
 /** Owner, 19 Dec call: the optional Series step, off for every shop until the owner turns it on. */
 public static function seriesOn(int $shop): bool { return \Illuminate\Support\Facades\Schema::hasColumn('ra_shops','catalogue_series_enabled') && (bool) DB::table('ra_shops')->where('id',$shop)->value('catalogue_series_enabled'); }
 public function seriesSetting(Request $r){$shop=$this->shop($r,true);abort_unless($r->user()->ra_role==='owner',403);abort_unless(\Illuminate\Support\Facades\Schema::hasColumn('ra_shops','catalogue_series_enabled'),404);
  $on=$r->boolean('enabled');DB::table('ra_shops')->where('id',$shop)->update(['catalogue_series_enabled'=>$on]);
  if(\Illuminate\Support\Facades\Schema::hasTable('ra_audit_logs'))DB::table('ra_audit_logs')->insert(['ra_shop_id'=>$shop,'actor_id'=>$r->user()->id,'action'=>'catalogue.series_'.($on?'on':'off'),'created_at'=>now(),'updated_at'=>now()]);
  return redirect()->route('ra.catalog2.library')->with('message','Series step turned '.($on?'on':'off').'.');}
 /** 'brand' when the shop puts Brand before Device type; otherwise 'type' (the default for every shop). */
 public static function brandFirst(int $shop): bool { return \Illuminate\Support\Facades\Schema::hasColumn('ra_shops','catalogue_level_order') && DB::table('ra_shops')->where('id',$shop)->value('catalogue_level_order')==='brand'; }
 public function orderSetting(Request $r){$shop=$this->shop($r,true);abort_unless(in_array($r->user()->ra_role,['owner','manager'],true),403);abort_unless(\Illuminate\Support\Facades\Schema::hasColumn('ra_shops','catalogue_level_order'),404);
  $first=$r->validate(['first'=>'required|in:type,brand'])['first'];DB::table('ra_shops')->where('id',$shop)->update(['catalogue_level_order'=>$first==='brand'?'brand':null]);
  if(\Illuminate\Support\Facades\Schema::hasTable('ra_audit_logs'))DB::table('ra_audit_logs')->insert(['ra_shop_id'=>$shop,'actor_id'=>$r->user()->id,'action'=>'catalogue.order_'.$first.'_first','created_at'=>now(),'updated_at'=>now()]);
  if($r->expectsJson())return response()->json(['ok'=>true,'first'=>$first]);
  return redirect()->route('ra.catalog2.library')->with('message',($first==='brand'?'Brand':'Device type').' now comes first.');}
 public function home(Request $r){$this->shop($r);return view('ra.catalog.home');}
 public function library(Request $r){$shop=$this->shop($r);return view('ra.catalog.library',[
  'types'=>DB::table('ra_device_types')->where('ra_shop_id',$shop)->orderBy('name')->get(),
  'brands'=>DB::table('ra_device_brands as b')->join('ra_device_types as t','t.id','=','b.device_type_id')->where('b.ra_shop_id',$shop)->select('b.*','t.name as type_name')->orderBy('t.name')->orderByRaw(\App\Support\RaBrandOrder::sql('b.name'))->orderBy('b.name')->get(),
  'masterImages'=>DB::table('ra_master_catalogue')->where('published',true)->whereNotNull('image_url')->get()->keyBy('id'),
  'series'=>self::seriesOn($shop)?DB::table('ra_device_series')->where('ra_shop_id',$shop)->orderBy('name')->get():collect(),
  'useSeries'=>self::seriesOn($shop),
  'brandFirst'=>self::brandFirst($shop),
  'brandOrder'=>\App\Support\RaBrandOrder::sort(DB::table('ra_device_brands')->where('ra_shop_id',$shop)->pluck('name')->unique()),
  'media'=>DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->get()->keyBy(fn($x)=>$x->entity_type.':'.$x->entity_id),
  'models'=>DB::table('ra_catalog_devices as d')->leftJoin('ra_device_types as t','t.id','=','d.device_type_id')->leftJoin('ra_device_brands as b','b.id','=','d.device_brand_id')->where('d.ra_shop_id',$shop)->select('d.*','t.name as type_name','b.name as brand_name')->orderByRaw(\App\Support\RaBrandOrder::sql('d.brand'))->orderBy('d.brand')->orderBy('d.model')->get()
 ]);}
 public function typeSave(Request $r){$shop=$this->shop($r,true);$d=$r->validate(['image'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:3072','name'=>'required|string|max:100','id'=>'nullable|integer']);$name=trim($d['name']);$id=(int)($d['id']??0);if($id)$this->row('ra_device_types',$shop,$id);
  if(DB::table('ra_device_types')->where('ra_shop_id',$shop)->whereRaw('LOWER(name)=?', [mb_strtolower($name)])->when($id,fn($q)=>$q->where('id','!=',$id))->exists())throw ValidationException::withMessages(['name'=>'Device type already exists.']);
  if($id){DB::transaction(function()use($shop,$id,$name){DB::table('ra_device_types')->where('id',$id)->where('ra_shop_id',$shop)->update(['name'=>$name,'updated_at'=>now()]);DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('device_type_id',$id)->update(['device_type'=>$name,'updated_at'=>now()]);});}
  else $id=DB::table('ra_device_types')->insertGetId(['ra_shop_id'=>$shop,'name'=>$name,'created_at'=>now(),'updated_at'=>now()]);
  \App\Http\Controllers\RaCatalogueMediaController::storeOptional($r,$shop,'type',$id);
  return redirect()->route('ra.catalog2.library',['section'=>'types','type'=>$id])->with('message','Device type saved.'); }
 public function seriesSave(Request $request) {
    $shop = $this->shop($request, true);
    $data = $request->validate(['device_brand_id' => 'required|integer', 'name' => 'required|string|max:100']);
    $brand = DB::transaction(function () use ($shop, $data) {
        $brand = DB::table('ra_device_brands')->where('ra_shop_id', $shop)
            ->where('id', $data['device_brand_id'])->lockForUpdate()->first();
        abort_unless($brand, 404);
        $name = trim($data['name']);
        $series = DB::table('ra_device_series')->where('ra_shop_id', $shop)->where('device_brand_id', $brand->id);
        if (!$series->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
            DB::table('ra_device_series')->insert(['ra_shop_id' => $shop, 'device_brand_id' => $brand->id, 'name' => $name]);
        }
        return $brand;
    });
    return redirect()->route('ra.catalog2.library', ['section'=>'brands','type'=>$brand->device_type_id,'brand'=>$brand->id])->with('message', 'Series saved.');
 }
 public function brandSave(Request $r){$shop=$this->shop($r,true);$d=$r->validate(['image'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:3072','name'=>'required|string|max:100','device_type_id'=>'required|integer','id'=>'nullable|integer']);$type=$this->row('ra_device_types',$shop,(int)$d['device_type_id']);$id=(int)($d['id']??0);if($id)$this->row('ra_device_brands',$shop,$id);$name=trim($d['name']);
  if(DB::table('ra_device_brands')->where('ra_shop_id',$shop)->where('device_type_id',$type->id)->whereRaw('LOWER(name)=?', [mb_strtolower($name)])->when($id,fn($q)=>$q->where('id','!=',$id))->exists())throw ValidationException::withMessages(['name'=>'Brand already exists under this device type.']);
  if($id){$old=$this->row('ra_device_brands',$shop,$id);$linked=DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('device_brand_id',$id);if((int)$old->device_type_id!==(int)$type->id && (clone $linked)->exists())throw ValidationException::withMessages(['device_type_id'=>'This brand has linked models. Keep it under its existing type.']);if($old->name!==$name && (DB::table('ra_repair_services')->where('ra_shop_id',$shop)->whereIn('device_id',(clone $linked)->select('id'))->exists() || DB::table('ra_catalog_repair_types as t')->join('ra_catalog_devices as d','d.id','=','t.device_id')->where('d.ra_shop_id',$shop)->where('d.device_brand_id',$id)->exists()))throw ValidationException::withMessages(['name'=>'Brand has linked repair services. Renaming could break counter-search references; retain the name.']);DB::transaction(function()use($shop,$id,$type,$name){DB::table('ra_device_brands')->where('id',$id)->where('ra_shop_id',$shop)->update(['device_type_id'=>$type->id,'name'=>$name,'updated_at'=>now()]);DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('device_brand_id',$id)->update(['brand'=>$name,'updated_at'=>now()]);});}
  else $id=DB::table('ra_device_brands')->insertGetId(['ra_shop_id'=>$shop,'device_type_id'=>$type->id,'name'=>$name,'created_at'=>now(),'updated_at'=>now()]);
  \App\Http\Controllers\RaCatalogueMediaController::storeOptional($r,$shop,'brand',$id);
  return redirect()->route('ra.catalog2.library',['section'=>'brands','type'=>$type->id,'brand'=>$id])->with('message','Brand saved.'); }
 public function modelSave(Request $r){$shop=$this->shop($r,true);$d=$r->validate(['image'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:3072','device_type_id'=>'required|integer','device_brand_id'=>'required|integer','model'=>'required|string|max:150','id'=>'nullable|integer']);$type=$this->row('ra_device_types',$shop,(int)$d['device_type_id']);$brand=$this->row('ra_device_brands',$shop,(int)$d['device_brand_id']);if((int)$brand->device_type_id!==(int)$type->id)throw ValidationException::withMessages(['device_brand_id'=>'Select a brand within the chosen device type.']);$id=(int)($d['id']??0);$model=trim($d['model']);
  $seriesId = $r->validate(['series_id'=>'nullable|integer|min:1'])['series_id'] ?? null;
  if ($seriesId && !DB::table('ra_device_series')->where('ra_shop_id',$shop)->where('device_brand_id',$brand->id)->where('id',$seriesId)->exists()) {
      throw ValidationException::withMessages(['series_id'=>'Select a series belonging to this brand.']);
  }
  if(DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('device_type_id',$type->id)->where('brand',$brand->name)->where('model',$model)->when($id,fn($q)=>$q->where('id','!=',$id))->exists())throw ValidationException::withMessages(['model'=>'This model already exists under this device type and brand.']);
  if($id){$old=$this->row('ra_catalog_devices',$shop,$id);$inUse=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('device_id',$id)->exists()||DB::table('ra_catalog_repair_types')->where('ra_shop_id',$shop)->where('device_id',$id)->exists()||DB::table('ra_catalog_product_details')->where('ra_shop_id',$shop)->where('device_id',$id)->exists()||DB::table('ra_accessory_model_links')->where('ra_shop_id',$shop)->where('device_id',$id)->exists();if($inUse && ($old->brand!==$brand->name || $old->model!==$model || ($old->device_type_id && (int)$old->device_type_id!==(int)$type->id)))throw ValidationException::withMessages(['model'=>'Linked model cannot be renamed or moved. Its existing repairs, products and accessories must remain correctly linked.']);DB::table('ra_catalog_devices')->where('id',$id)->where('ra_shop_id',$shop)->update(['series_id'=>$r->exists('series_id') ? $seriesId : ($old->device_brand_id == $brand->id ? $old->series_id : null),'device_type_id'=>$type->id,'device_brand_id'=>$brand->id,'device_type'=>$type->name,'brand'=>$brand->name,'model'=>$model,'updated_at'=>now()]);}
  else $id=DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id'=>$shop,'device_type_id'=>$type->id,'device_brand_id'=>$brand->id,'series_id'=>$seriesId,'category_id'=>null,'device_type'=>$type->name,'brand'=>$brand->name,'model'=>$model,'active'=>1,'created_at'=>now(),'updated_at'=>now()]);
  \App\Http\Controllers\RaCatalogueMediaController::storeOptional($r,$shop,'model',$id);
  return redirect()->route('ra.catalog2.library',['section'=>'models','type'=>$type->id,'brand'=>$brand->id,'model'=>$id])->with('message','Model saved.'); }
 public function remove(Request $r,string $kind,int $id)
 {
  $shop=$this->shop($r,true);
  $targets=['types'=>['type','ra_device_types'],'brands'=>['brand','ra_device_brands'],'models'=>['model','ra_catalog_devices']];
  abort_unless(isset($targets[$kind]),404);
  [$entity,$table]=$targets[$kind];
  $this->row($table,$shop,$id);
  DB::transaction(function () use ($shop,$entity,$table,$id) {
   app(\App\Services\RaTradeConditions::class)->guardCatalogueRemoval($shop,$entity,$id);
   if ($entity==='model') \App\Services\ShopRepairQuotations::guardModelRemoval($shop,$id);
   $target=DB::table($table)->where('ra_shop_id',$shop)->where('id',$id);
   abort_unless((clone $target)->lockForUpdate()->first(['id']),404);
   $dependencies=match($entity) {
    'type'=>[['ra_device_brands','device_type_id'],['ra_catalog_devices','device_type_id']],
    'brand'=>[['ra_device_series','device_brand_id'],['ra_catalog_devices','device_brand_id']],
    'model'=>[['ra_repair_services','device_id'],['ra_catalog_repair_types','device_id'],
      ['ra_catalog_product_details','device_id'],['ra_accessory_model_links','device_id']],
   };
   foreach ($dependencies as [$related,$column]) {
    if (DB::table($related)->where('ra_shop_id',$shop)->where($column,$id)->exists()) {
     throw ValidationException::withMessages(['record'=>'This entry is linked to other records and cannot be deleted.']);
    }
   }
   $target->delete();
   DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->where('entity_type',$entity)->where('entity_id',$id)->delete();
  },3);
  return back()->with('message','Unused record deleted.');
 }
 public function accessories(Request $r){$shop=$this->shop($r);return view('ra.catalog.compatibility',[
  'products'=>DB::table('ra_products as p')->join('ra_catalog_product_details as x','x.product_id','=','p.id')->where('p.ra_shop_id',$shop)->where('x.ra_shop_id',$shop)->where('x.channel','accessories')->select('p.id','p.name','p.sku','p.is_active')->orderBy('p.name')->get(),
  'media'=>DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->get()->keyBy(fn($x)=>$x->entity_type.':'.$x->entity_id),
  'models'=>DB::table('ra_catalog_devices as d')->where('d.ra_shop_id',$shop)->orderByRaw(\App\Support\RaBrandOrder::sql('d.brand'))->orderBy('d.brand')->orderBy('d.model')->get(),
  'links'=>DB::table('ra_accessory_model_links')->where('ra_shop_id',$shop)->get()->groupBy('product_id')]);}
 public function compatibilitySave(Request $r,int $productId){$shop=$this->shop($r,true);$d=$r->validate(['device_ids'=>'array','device_ids.*'=>'integer|distinct']);$product=DB::table('ra_catalog_product_details')->where('ra_shop_id',$shop)->where('product_id',$productId)->where('channel','accessories')->first();abort_unless($product,404);$ids=array_map('intval',$d['device_ids']??[]);if($ids && DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->whereIn('id',$ids)->count()!==count($ids))throw ValidationException::withMessages(['device_ids'=>'One or more models are not in your shop.']);DB::transaction(function()use($shop,$productId,$ids){DB::table('ra_accessory_model_links')->where('ra_shop_id',$shop)->where('product_id',$productId)->delete();foreach($ids as $id)DB::table('ra_accessory_model_links')->insert(['ra_shop_id'=>$shop,'product_id'=>$productId,'device_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);});return back()->with('message','Accessory compatibility updated. Empty selection means general accessory.');}
}
