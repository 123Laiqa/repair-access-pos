<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\RaTradeConditions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RaSellValuationController extends Controller {
 private function shop(Request $r,bool $write=false,bool $owner=false): int {
  $u=$r->user();
  abort_unless($u && $u->ra_status==='active' && !$u->trashed() && $u->ra_shop_id,403);
  $roles=$owner?['owner']:($write?['owner','manager']:['owner','manager','cashier','technician']);
  abort_unless(in_array($u->ra_role,$roles,true),403);
  abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
  return (int)$u->ra_shop_id;
 }
 private function record(int $shop,int $id,bool $lock=false): object {
  $q=DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->where('id',$id);
  if($lock)$q->lockForUpdate();
  $row=$q->first();abort_unless($row,404);return $row;
 }
 private function priceFields(Request $r,int $shop): array {
  $data=$r->validate([
   'device_id'=>'required|integer','category_id'=>'nullable|integer','storage_gb'=>'nullable|integer|min:0|max:65535',
   'memory_gb'=>'nullable|integer|min:0|max:65535','colour'=>'nullable|string|max:80',
   'trade_condition_id'=>'nullable|integer|min:1','condition'=>'required_without:trade_condition_id|nullable|string|max:80',
   'grade'=>'nullable|string|max:40',
   'offer'=>'required|numeric|min:0|max:99999999.99','notes'=>'nullable|string|max:3000',
   'active'=>'nullable|boolean','publish_website'=>'sometimes|required|boolean'
  ]);
  abort_unless(DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('id',$data['device_id'])->where('active',true)->exists(),422,'Choose a model from your shop.');
  $catId=$data['category_id']??null;
  if($catId){$cat=DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('id',$catId)->where('active',1)->first();
   if(!$cat || DB::table('ra_category_junk')->where('ra_shop_id',$shop)->where('category_id',$catId)->exists())throw ValidationException::withMessages(['category_id'=>'Choose an active shared category from your shop.']);}
  $data['category_id']=$catId;
  $offer=(string)$data['offer'];
  if(!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/',$offer))throw ValidationException::withMessages(['offer'=>'Enter a valid amount with up to two decimal places.']);
  [$whole,$cents]=array_pad(explode('.',$offer,2),2,'');
  $data['offer_pence']=((int)$whole)*100+(int)str_pad($cents,2,'0');
  $data['storage_gb']=isset($data['storage_gb']) ? (int)$data['storage_gb'] : null;
  $data['memory_gb']=isset($data['memory_gb']) ? (int)$data['memory_gb'] : null;
  $data['colour']=isset($data['colour']) ? trim($data['colour']) : null;
  $data['active']=$r->boolean('active');
  unset($data['offer']);
  return $data;
 }
 private function validation(Request $r,int $shop,?int $exclude=null): array {
  $data=$this->priceFields($r,$shop);
  $conditions=app(RaTradeConditions::class);
  $legacy=!isset($data['trade_condition_id']);
  if ($legacy) {
   if (!$r->filled('grade')) throw ValidationException::withMessages(['trade_condition_id'=>'Choose a condition for this device.']);
   $definition=$r->user()->ra_role==='owner'
    ? $conditions->resolveLegacyName($shop,(int)$data['device_id'],trim($data['condition']),(int)$r->user()->id)
    : $conditions->resolveName($shop,(int)$data['device_id'],trim($data['condition']));
   $conditionId=(int)$definition['id'];
  } else {
   $conditionId=(int)$data['trade_condition_id'];
  }
  unset($data['grade'],$data['condition'],$data['trade_condition_id']);
  try {
   $fields=$conditions->valuationFields($shop,(int)$data['device_id'],$conditionId,$data,$exclude,true);
  } catch(ValidationException $error) {
   if ($legacy) throw ValidationException::withMessages($error->errors()+['grade'=>collect($error->errors())->flatten()->first()]);
   throw $error;
  }
  return $data+$fields;
 }

 private function pricingForm(int $shop,?object $value=null,?array $knownConditions=null): array
 {
  $types=DB::table('ra_device_types')->where('ra_shop_id',$shop)->orderBy('name')->get();
  $brands=DB::table('ra_device_brands')->where('ra_shop_id',$shop)->orderByRaw(\App\Support\RaBrandOrder::sql('name'))->orderBy('name')->get();
  $models=DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('active',1)->orderByRaw(\App\Support\RaBrandOrder::sql('brand'))->orderBy('brand')->orderBy('model')->get();
  $categories=DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('active',1)->whereNotIn('id',DB::table('ra_category_junk')->where('ra_shop_id',$shop)->select('category_id'))->orderBy('name')->get();
  $conditions=array_values(array_filter($knownConditions ?? app(RaTradeConditions::class)->definitions($shop),fn($c)=>$c['active']));
  return compact('types','brands','models','categories','conditions','value');
 }

 public function edit(Request $r,int $id)
 {
  $shop=$this->shop($r,true);
  $row=$this->record($shop,$id);
  abort_if($row->junked_at!==null || !empty($row->condition_review),409,'Review the existing offer before editing.');
  return view('ra.catalog.sell_price_edit',$this->pricingForm($shop,$row));
 }

 public function remap(Request $request,int $id,RaTradeConditions $conditions)
 {
  $shop=$this->shop($request,true,true);
  $source=collect($conditions->unmapped($shop))->firstWhere('id',$id);
  abort_unless($source,404);
  return view('ra.catalog.sell_price_remap',$this->pricingForm($shop)+['source'=>$source]);
 }

 public function resolveUnmapped(Request $request,int $id,RaTradeConditions $conditions)
 {
  $shop=$this->shop($request,true,true);
  $review=$request->validate(['version'=>'required|string','reviewed'=>'accepted','trade_condition_id'=>'required|integer|min:1',
   'active'=>'required|boolean','publish_website'=>'required|boolean']);
  $data=$this->priceFields($request,$shop);
  $conditions->resolveUnmapped($shop,(int)$request->user()->id,$id,$review['version'],(int)$data['device_id'],(int)$data['trade_condition_id'],
   $data,(int)$data['offer_pence'],(bool)$data['active'],(bool)$data['publish_website']);
  return redirect()->route('ra.sell.conditions.index')->with('message','Replacement offer saved. The original offer is preserved in the price history.');
 }

 public function index(Request $r) {
  $shop=$this->shop($r);
  $domain=app(RaTradeConditions::class);
  $definitions=collect($domain->definitions($shop))->keyBy('id');
  $q=DB::table('ra_sell_valuations as v')->join('ra_catalog_devices as d',function($j){$j->on('d.id','=','v.device_id')->on('d.ra_shop_id','=','v.ra_shop_id');})
    ->where('v.ra_shop_id',$shop)->select('v.*','d.brand as device_brand','d.model as device_model','d.device_type_id','d.device_brand_id','d.active as model_active');
  $mode=$r->query('view','active');
  if($mode==='junk')$q->whereNotNull('v.junked_at');
  elseif($mode!=='all')$q->whereNull('v.junked_at')->where(fn($r)=>$r->whereNull('v.condition_review')->orWhere('v.condition_review','!=','superseded'));
  if($search=trim((string)$r->query('q',''))) {
   $ids=$definitions->filter(fn($condition)=>mb_stripos($condition['name'],$search)!==false)->keys()->all();
   $q->where(function($f)use($search,$ids){$f->where('d.brand','like','%'.$search.'%')->orWhere('d.model','like','%'.$search.'%')->orWhereIn('v.trade_condition_id',$ids);});
  }
  $rows=$q->orderByDesc('v.id')->paginate(30)->withQueryString();
  foreach($rows as $row) {
   $definition=$definitions->get($row->trade_condition_id);
   $row->condition_name=$definition['name'] ?? $row->condition;
   $model=(object)['id'=>$row->device_id,'type_id'=>$row->device_type_id,'brand_id'=>$row->device_brand_id];
   $row->effective_condition=(bool)$row->model_active && $definition && $definition['active'] && $domain->matches($definition,$model);
  }
  $canEdit=in_array($r->user()->ra_role,['owner','manager'],true);
  return view('ra.catalog.sell_valuations',compact('rows','mode','canEdit')+['canPurge'=>$r->user()->ra_role==='owner']+($canEdit?$this->pricingForm($shop,null,$definitions->all()):[]));
 }
 public function store(Request $r)
 {
  $shop=$this->shop($r,true);
  DB::transaction(function () use ($shop,$r) {
   DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first();
   $data=$this->validation($r,$shop);
   DB::table('ra_sell_valuations')->insert($data+['ra_shop_id'=>$shop,'created_at'=>now(),'updated_at'=>now()]);
  },3);
  return redirect()->route('ra.sell.index')->with('message','Sell To Us valuation saved. No stock or customer transaction was created.');
 }

 public function update(Request $r,int $id)
 {
  $shop=$this->shop($r,true);
  DB::transaction(function () use ($shop,$id,$r) {
   DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first();
   $row=$this->record($shop,$id,true);
   abort_if($row->junked_at!==null || !empty($row->condition_review),409,'Review the existing offer before editing.');
   $data=$this->validation($r,$shop,$id);
   DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->where('id',$id)->update($data+['updated_at'=>now()]);
  },3);
  return redirect()->route('ra.sell.index')->with('message','Valuation updated.');
 }
 public function junk(Request $r,int $id){$shop=$this->shop($r,true);DB::transaction(function()use($shop,$id,$r){$row=$this->record($shop,$id,true);abort_if(!empty($row->condition_review),409,'Keep historical offers available for review.');if($row->junked_at!==null)return;DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->where('id',$id)->update(['junked_at'=>now(),'junked_by'=>$r->user()->id,'was_active'=>$row->active,'active'=>false,'updated_at'=>now()]);});return back()->with('message','Valuation moved to Junk.');}
 public function restore(Request $r,int $id){$shop=$this->shop($r,true);DB::transaction(function()use($shop,$id){$row=$this->record($shop,$id,true);abort_if(!empty($row->condition_review),409,'Keep historical offers available for review.');abort_if($row->junked_at===null,409,'Valuation is not in Junk.');DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->where('id',$id)->update(['junked_at'=>null,'junked_by'=>null,'active'=>(bool)$row->was_active,'was_active'=>null,'updated_at'=>now()]);});return back()->with('message','Valuation restored.');}
 public function permanent(Request $r,int $id){$shop=$this->shop($r,true,true);DB::transaction(function()use($shop,$id){$row=$this->record($shop,$id,true);abort_if(!empty($row->condition_review),409,'Historical offers must be retained.');abort_if($row->junked_at===null,409,'Move the valuation to Junk first.');
  if(DB::table('ra_catalog_buy_intakes')->where('ra_shop_id',$shop)->where('trade_valuation_id',$id)->exists())
   throw ValidationException::withMessages(['valuation'=>'This valuation is linked to a device intake and must be kept.']);
  // Check foreign-key references before deletion; never cascade into transactions.
  $refs=DB::select('SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=?',['ra_sell_valuations']);
  foreach($refs as $ref){if(DB::table($ref->TABLE_NAME)->where($ref->COLUMN_NAME,$id)->exists())throw ValidationException::withMessages(['valuation'=>'This valuation has linked records and cannot be permanently deleted.']);}
  DB::table('ra_sell_valuations')->where('ra_shop_id',$shop)->where('id',$id)->delete();
 });return redirect()->route('ra.sell.index',['view'=>'junk'])->with('message','Unused valuation permanently deleted. Shared device library unchanged.');}
}
