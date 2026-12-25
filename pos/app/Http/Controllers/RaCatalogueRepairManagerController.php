<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class RaCatalogueRepairManagerController extends Controller {
 public function index(Request $r){
  $u=$r->user();abort_unless($u && $u->ra_status==='active' && !$u->trashed() && $u->ra_shop_id && in_array($u->ra_role,['owner','manager','cashier','technician'],true),403);
  $shop=(int)$u->ra_shop_id;abort_unless(DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists(),403);
  $repairTypeNames=DB::table('ra_repair_type_names')->orderBy('name')->get();
  $categories=DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('active',1)->whereNotIn('id',DB::table('ra_category_junk')->where('ra_shop_id',$shop)->select('category_id'))->orderBy('name')->get();
  $types=DB::table('ra_device_types')->where('ra_shop_id',$shop)->orderBy('name')->get();
  $brands=DB::table('ra_device_brands')->where('ra_shop_id',$shop)->orderByRaw(\App\Support\RaBrandOrder::sql('name'))->orderBy('name')->get();
  $models=DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->orderByRaw(\App\Support\RaBrandOrder::sql('brand'))->orderBy('brand')->orderBy('model')->get();
  $repairs=DB::table('ra_catalog_repair_types as r')->join('ra_catalog_devices as d',function($join){$join->on('d.id','=','r.device_id')->on('d.ra_shop_id','=','r.ra_shop_id');})->where('r.ra_shop_id',$shop)->select('r.id','r.name','r.price_pence','r.device_id','r.category_id','d.brand','d.model')->orderBy('d.brand')->orderBy('d.model')->orderBy('r.name')->get();
  $counter=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->orderByRaw(\App\Support\RaBrandOrder::sql('device_brand'))->orderBy('device_brand')->orderBy('device_model')->orderBy('repair_name')->get();
  $typeNames=$types->pluck('name','id');
  $modelTypes=$models->mapWithKeys(fn($model)=>[$model->id=>$typeNames->get($model->device_type_id)]);
  foreach ($repairs as $repair) $repair->device_type=$modelTypes->get($repair->device_id);
  foreach ($counter as $service) $service->device_type=$modelTypes->get($service->device_id);
  $junk=DB::table('ra_counter_repair_junk')->where('ra_shop_id',$shop)->get()->keyBy('repair_service_id');
  return view('ra.catalog.repairs',compact('types','brands','models','categories','repairs','counter','junk','repairTypeNames')+['canEdit'=>in_array($u->ra_role,['owner','manager'],true),'canPurge'=>$u->ra_role==='owner']);
 }
}
