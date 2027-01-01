<?php
namespace App\Http\Controllers;
use App\Support\RaRepairServiceIdentity as Identity;
use App\Models\RaBranch;
use App\Services\RaCustomerRecords;
use App\Services\RaTradeConditions;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RaCatalogueController extends Controller {
 private function shop(Request $r,bool $write=false):int {
  $u=$r->user();abort_unless($u && $u->ra_status==='active' && !$u->trashed() && $u->ra_shop_id,403);
  abort_unless(in_array($u->ra_role,$write?['owner','manager']:['owner','manager','cashier','technician'],true),403);
  abort_unless(DB::table('ra_shops')->where('id',$u->ra_shop_id)->where('status','approved')->exists(),403);
  return (int)$u->ra_shop_id;
 }
 private function money($value):int {return (int)round((float)$value*100);}
 private function sharedActiveCategory(int $shop, ?int $id): ?object {
  if(!$id)return null; // Optional for legacy clients and pre-existing records.
  $category=DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('id',$id)->first();
  if(!$category || !$category->active || DB::table('ra_category_junk')->where('ra_shop_id',$shop)->where('category_id',$id)->exists())
    throw ValidationException::withMessages(['category_id'=>'Select an active shared category for your shop.']);
  return $category;
 }

 private function scoped(string $table,int $shop,?int $id,bool $nullable=true):?object{
  if(!$id){if($nullable)return null;throw ValidationException::withMessages(['selection'=>'Selection required.']);}
  $row=DB::table($table)->where('ra_shop_id',$shop)->where('id',$id)->first();abort_unless($row,422,'Selected record is unavailable for your shop.');return $row;
 }
 public function index(Request $r){$shop=$this->shop($r);
  $categories=DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->orderBy('channel')->orderBy('name')->get();
  $devices=DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->orderByRaw(\App\Support\RaBrandOrder::sql('brand'))->orderBy('brand')->orderBy('model')->get();
  $repairs=DB::table('ra_catalog_repair_types as t')->join('ra_catalog_devices as d','d.id','=','t.device_id')->where('t.ra_shop_id',$shop)->select('t.*','d.brand','d.model')->orderByDesc('t.id')->limit(100)->get();
  $products=DB::table('ra_products as p')->leftJoin('ra_catalog_product_details as x','x.product_id','=','p.id')->where('p.ra_shop_id',$shop)->select('p.*','x.channel','x.category_id','x.device_id','x.grade','x.colour','x.storage_gb','x.memory_gb','x.accessory_type','x.condition','x.compatibility','x.connector','x.wattage','x.extra_specs','x.brand as detail_brand')->orderByDesc('p.id')->limit(100)->get();
  $customerQuery = DB::table('ra_customers')->where('ra_shop_id', $shop)->select('id', 'name');
  $customers = (clone $customerQuery)->orderBy('name')->orderBy('id')->limit(300)->get();
  if ($matches = $r->session()->get('buyback_match_ids')) {
   $customers = $customers->merge($customerQuery->whereIn('id', $matches)->get())->unique('id')->values();
  }
  $branches=RaBranch::availableTo($r->user())->orderBy('name')->get();
  $intakes=DB::table('ra_catalog_buy_intakes as b')->join('ra_products as p','p.id','=','b.product_id')->where('b.ra_shop_id',$shop)->whereColumn('p.ra_shop_id','b.ra_shop_id')
      ->when($r->user()->ra_role !== 'owner',fn($query)=>$query->whereIn('b.ra_branch_id',$branches->pluck('id')))
      ->select('b.*','p.name as product_name')->latest('b.id')->limit(30)->get();
  $sellerIds=\App\Services\RaSellerIds::on($shop) && in_array($r->user()->ra_role,['owner','manager'],true) ? DB::table('ra_seller_ids')->where('ra_shop_id',$shop)->whereIn('ra_catalog_buy_intake_id',$intakes->pluck('id'))->where(fn($q)=>$q->whereNotNull('id_at')->orWhereNotNull('person_at'))->pluck('id','ra_catalog_buy_intake_id') : null;
  $categoryImages=DB::table('ra_catalog_media')->where('ra_shop_id',$shop)->where('entity_type','category')->get()->keyBy('entity_id');
  $canCreateCustomer = app(RaCustomerRecords::class)->canManage($r);
  return view('ra.catalog.index',compact('categories','devices','repairs','products','customers','branches','intakes','categoryImages','canCreateCustomer','sellerIds')+['canEdit'=>in_array($r->user()->ra_role,['owner','manager'],true)]);
 }
 public function category(Request $r){$shop=$this->shop($r,true);$d=$r->validate(['name'=>'required|string|max:120','channel'=>'nullable|in:repair,buy,accessories','parent_id'=>'nullable|integer','image'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:3072']);
  $parent=$this->scoped('ra_catalog_categories',$shop,$d['parent_id']??null);
  if($parent && (!$parent->active || DB::table('ra_category_junk')->where('ra_shop_id',$shop)->where('category_id',$parent->id)->exists()))throw ValidationException::withMessages(['parent_id'=>'Choose an active parent category.']);
  if($parent && $parent->parent_id)throw ValidationException::withMessages(['parent_id'=>'Choose a top-level category.']);
  if(DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('parent_id',$parent->id??null)->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($d['name']))])->exists())throw ValidationException::withMessages(['name'=>'This category already exists under the selected parent.']);
   $newId=DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id'=>$shop,'name'=>trim($d['name']),'channel'=>'buy','parent_id'=>$parent->id??null,'created_at'=>now(),'updated_at'=>now()]);\App\Http\Controllers\RaCatalogueMediaController::storeOptional($r,$shop,'category',$newId);return back()->with('message','Category saved.');
 }
 public function device(Request $r){
  $this->shop($r,true);
  return redirect()->route('ra.catalog2.library',['section'=>'models','add'=>'models'],303);
 }
 public function repair(Request $r){$shop=$this->shop($r,true);$d=$r->validate(['publish_website'=>'sometimes|required|boolean','device_id'=>'required|integer','category_id'=>'nullable|integer','name'=>'required|string|max:160','price'=>'required|numeric|min:0|max:100000']);$device=$this->scoped('ra_catalog_devices',$shop,$d['device_id'],false);
  $category=$this->sharedActiveCategory($shop,$d['category_id']??null);
  $name=trim($d['name']);if(DB::table('ra_catalog_repair_types')->where('ra_shop_id',$shop)->where('device_id',$device->id)->where('name',$name)->exists())throw ValidationException::withMessages(['name'=>'This repair type already exists for the model.']);
  DB::transaction(function()use($shop,$d,$device,$name,$category){DB::table('ra_catalog_repair_types')->insert(['ra_shop_id'=>$shop,'device_id'=>$device->id,'category_id'=>$category->id??null,'name'=>$name,'price_pence'=>$this->money($d['price']),'created_at'=>now(),'updated_at'=>now()]);
   // Keep the existing counter repair search catalogue populated.
   Identity::save($shop,$device,$name,['category_id'=>$category->id??null,'price_pence'=>$this->money($d['price']),'is_active'=>1]+array_intersect_key($d,['publish_website'=>true]));
  });return back()->with('message','Repair type added and made available to counter booking.');
 }
 private function details(Request $r,int $shop):array{
  $d=$r->validate(['channel'=>'required|in:buy,accessories','category_id'=>'required|integer','device_id'=>'nullable|integer','name'=>'required|string|max:180','sku'=>'required|string|max:100','barcode'=>'nullable|string|max:120','price'=>'required|numeric|min:0|max:1000000','cost'=>'required|numeric|min:0|max:1000000','vat_bps'=>'required|in:0,500,2000','brand'=>'nullable|string|max:100','grade'=>'nullable|string|max:40','condition'=>'nullable|string|max:80','colour'=>'nullable|string|max:80','storage_gb'=>'nullable|integer|min:0|max:65535','memory_gb'=>'nullable|integer|min:0|max:65535','accessory_type'=>'nullable|string|max:80','compatibility'=>'nullable|string|max:180','connector'=>'nullable|string|max:80','wattage'=>'nullable|string|max:40','extra_specs'=>'nullable|string|max:2000','serialized'=>'nullable|boolean','is_active'=>'nullable|boolean']);
  $cat=$this->scoped('ra_catalog_categories',$shop,$d['category_id'],false);if(!$cat->active || DB::table('ra_category_junk')->where('ra_shop_id',$shop)->where('category_id',$cat->id)->exists())throw ValidationException::withMessages(['category_id'=>'Restore this category before selecting it.']);
  // Product details keep their channel; the category ID is shared across modules.
  $device=$this->scoped('ra_catalog_devices',$shop,$d['device_id']??null);if($device && $d['channel']!=='buy')throw ValidationException::withMessages(['device_id'=>'Device models are for Buy products.']);
  $json=null;if(trim($d['extra_specs']??'')!==''){$json=json_decode($d['extra_specs'],true);if(!is_array($json)||array_is_list($json))throw ValidationException::withMessages(['extra_specs'=>'Provide a JSON object, for example {"Bluetooth":"5.3"}.']);}
  $product=['name'=>trim($d['name']),'sku'=>trim($d['sku']),'category'=>$cat->name,'barcode'=>$d['barcode']??null,'price_pence'=>$this->money($d['price']),'cost_pence'=>$this->money($d['cost']),'vat_bps'=>(int)$d['vat_bps'],'serialized'=>$r->boolean('serialized')||$d['channel']==='buy','is_active'=>$r->boolean('is_active')];
  $spec=['ra_shop_id'=>$shop,'channel'=>$d['channel'],'category_id'=>$cat->id,'device_id'=>$device->id??null,'brand'=>$d['brand']??($device->brand??null),'grade'=>$d['grade']??null,'condition'=>$d['condition']??null,'colour'=>$d['colour']??null,'storage_gb'=>$d['storage_gb']??null,'memory_gb'=>$d['memory_gb']??null,'accessory_type'=>$d['accessory_type']??null,'compatibility'=>$d['compatibility']??null,'connector'=>$d['connector']??null,'wattage'=>$d['wattage']??null,'extra_specs'=>$json?json_encode($json):null];
  return [$product,$spec];
 }
 public function product(Request $r){$shop=$this->shop($r,true);[$p,$spec]=$this->details($r,$shop);if(DB::table('ra_products')->where('ra_shop_id',$shop)->where('sku',$p['sku'])->exists())throw ValidationException::withMessages(['sku'=>'SKU already exists.']);
  DB::transaction(function()use($shop,$p,$spec){$id=DB::table('ra_products')->insertGetId($p+['ra_shop_id'=>$shop,'publish_website'=>false,'created_at'=>now(),'updated_at'=>now()]);DB::table('ra_catalog_product_details')->insert($spec+['product_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);});return back()->with('message','Product saved. Add opening stock via Inventory, or record a customer buyback below.');
 }
 public function updateProduct(Request $r,int $id){$shop=$this->shop($r,true);if(\Illuminate\Support\Facades\Schema::hasTable('ra_accessory_junk') && DB::table('ra_accessory_junk')->where('ra_shop_id',$shop)->where('product_id',$id)->exists()) throw ValidationException::withMessages(['product'=>'Restore this accessory from Junk before editing.']); $existing=$this->scoped('ra_products',$shop,$id,false);[$p,$spec]=$this->details($r,$shop);
  if(DB::table('ra_products')->where('ra_shop_id',$shop)->where('sku',$p['sku'])->where('id','!=',$id)->exists())throw ValidationException::withMessages(['sku'=>'SKU already exists.']);
  if((bool)$existing->serialized!==(bool)$p['serialized'] && (DB::table('ra_stocks')->where('ra_product_id',$id)->where('quantity','>',0)->exists()||DB::table('ra_serial_units')->where('ra_product_id',$id)->exists()))throw ValidationException::withMessages(['serialized'=>'Cannot change serial tracking after stock exists.']);
  DB::transaction(function()use($shop,$id,$p,$spec){DB::table('ra_products')->where('id',$id)->where('ra_shop_id',$shop)->update($p+['updated_at'=>now()]);DB::table('ra_catalog_product_details')->updateOrInsert(['product_id'=>$id],$spec+['updated_at'=>now(),'created_at'=>now()]);});return back()->with('message','Product details updated.');
 }
 private function skuOffers(int $shop,object $detail,?int $valuationId=null,bool $lock=false): array
 {
  if (!$detail->device_id) return [];
  $model=(int)$detail->device_id;
  $conditions=app(RaTradeConditions::class);
  $rates=$conditions->offers($shop,false,$valuationId,$lock,[$model]);
  // Match the exact SKU with the same storage, RAM and colour rules as catalogue pricing.
  return array_values(array_filter($rates,static fn($rate)=>
   $conditions->variantKey($model,(int)$rate->trade_condition_id,(array)$detail)===$rate->condition_variant_key
  ));
 }

 public function intakeOffers(Request $r,int $product)
 {
  $shop=$this->shop($r,true);
  $detail=DB::table('ra_catalog_product_details as d')
   ->join('ra_products as p',function($join){$join->on('p.id','=','d.product_id')->on('p.ra_shop_id','=','d.ra_shop_id');})
   ->where('d.ra_shop_id',$shop)->where('d.product_id',$product)->where('d.channel','buy')
   ->where('p.serialized',true)->select('d.*')->first();
  abort_unless($detail,404);
  return response()->json(['offers'=>array_map(static fn($rate)=>[
   'id'=>(int)$rate->id,'condition'=>$rate->condition_name,'pence'=>(int)$rate->offer_pence,
  ],$this->skuOffers($shop,$detail))])->header('Cache-Control','private, no-store');
 }

 public function intake(Request $r)
 {
  $shop = $this->shop($r, true);
  $newCustomer = $r->input('customer_id') === 'new';
  $d = $r->validate([
   'product_id' => 'required|integer', 'branch_id' => 'required|integer',
   'customer_id' => $newCustomer ? 'required|in:new' : 'required|integer|min:1',
   'new_name' => 'exclude_unless:customer_id,new|required|string|max:160',
   'new_email' => 'exclude_unless:customer_id,new|nullable|email:rfc|max:255',
   'new_phone' => 'exclude_unless:customer_id,new|nullable|string|max:40',
   'trade_valuation_id' => 'nullable|integer|min:1',
   'imei2' => 'nullable|string|max:60', 'serial' => 'required|string|max:120', 'acquisition_price' => 'required|numeric|min:0|max:1000000',
   'payment_method' => 'required|in:cash,bank_transfer,other', 'notes' => 'nullable|string|max:2000',
   'seller_ownership_declared' => config('ra_buyback.hold_until_verified',false) ? 'accepted' : 'nullable',
   'seller_declaration_reference' => config('ra_buyback.hold_until_verified',false) ? 'required|string|min:5|max:160' : 'nullable|string|max:160',
  ]);
  $product = $this->scoped('ra_products', $shop, $d['product_id'], false);
  $detail = DB::table('ra_catalog_product_details')->where('ra_shop_id', $shop)->where('product_id', $product->id)->first();
  abort_unless($detail && $detail->channel === 'buy' && $product->serialized, 422, 'Buyback requires a serial-tracked Buy product.');
  $this->scoped('ra_branches', $shop, $d['branch_id'], false);
  $customerId = $newCustomer ? null : $this->scoped('ra_customers', $shop, $d['customer_id'], false)->id;
  $serial = trim($d['serial']);
  // With the IMEI scanner on, a phone the shop sold before can be bought back on its own record, and a second IMEI is kept.
  $scan = \App\Services\RaScanStock::on($shop);
  $imei = $scan ? \App\Services\RaScanStock::imei($serial) : null;
  $second = $scan && trim((string) ($d['imei2'] ?? '')) !== '' ? \App\Services\RaScanStock::imei($d['imei2']) : null;
  if ($scan && !$second && trim((string) ($d['imei2'] ?? '')) !== '') throw ValidationException::withMessages(['imei2' => 'The second IMEI is not right. An IMEI has 15 digits.']);
  $contact = $newCustomer ? ['name' => $d['new_name'], 'email' => $d['new_email'] ?? null, 'phone' => $d['new_phone'] ?? null] : [];
  $records = app(RaCustomerRecords::class);
  $intakeId = 0;
  try {
   DB::transaction(function () use ($r, $shop, $d, $product, $customerId, $serial, $contact, $records, &$intakeId, $scan, $imei, $second) {
    if ($scan) DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']); // the same order as Stock In
    $holdForReview = (bool) config('ra_buyback.hold_until_verified', false);
    $purchasePence=$this->money($d['acquisition_price']);
    $rate=null;
    if (isset($d['trade_valuation_id'])) {
     // Both rate editing and condition assignment use this shop's transaction lock.
     DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first();
     $detail=DB::table('ra_catalog_product_details')->where('ra_shop_id',$shop)
      ->where('product_id',$product->id)->where('channel','buy')->lockForUpdate()->first();
     $matches=$detail ? $this->skuOffers($shop,$detail,(int)$d['trade_valuation_id'],true) : [];
     $rate=$matches[0] ?? null;
     if (!$rate || (int)$rate->offer_pence!==$purchasePence) {
      throw ValidationException::withMessages(['trade_valuation_id'=>'The selected condition or its price has changed. Select the condition again or enter an agreed price.']);
     }
     $purchasePence=(int)$rate->offer_pence;
    }
    $branch = RaBranch::availableTo($r->user())->whereKey($d['branch_id'])->lockForUpdate()->first();
    abort_unless($branch, 403, 'Branch is unavailable or not assigned to you.');
    $before = $imei ? \App\Services\RaScanStock::look($shop, $imei) : null;
    $again = $before && in_array($before['k'], ['sold', 'gone'], true);
    if (!$again && (($before && $before['k'] !== 'new') || DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('serial', $serial)->exists())) {
     throw ValidationException::withMessages(['serial' => 'IMEI or serial already exists in this shop.']);
    }
    if ($customerId === null) {
     $customerId = $records->save($r, null, $contact)['customer_id'];
    }
    if ($again) {
     $unit = \App\Services\RaScanStock::buyBack($shop, (int) $branch->id, (int) $r->user()->id, (int) $product->id, $imei, $holdForReview ? 'pending_verification' : 'in_stock');
     $serial = $before['unit']->serial;
    } else try {
     $unit = DB::table('ra_serial_units')->insertGetId([
      'ra_shop_id' => $shop, 'ra_branch_id' => $branch->id, 'ra_product_id' => $product->id,
      'serial' => $serial, 'status' => $holdForReview ? 'pending_verification' : 'in_stock', 'created_at' => now(), 'updated_at' => now(),
     ]);
    } catch (UniqueConstraintViolationException $exception) {
     throw ValidationException::withMessages(['serial' => 'IMEI or serial already exists in this shop.']);
    }
    if ($second) \App\Services\RaScanStock::second($shop, (int) $unit, $second === $serial ? null : $second);
    if ($again && $imei !== $serial && !$second) \App\Services\RaScanStock::second($shop, (int) $unit, $imei);
    if (!$holdForReview && !$again) {
    $stockKey = ['ra_shop_id' => $shop, 'ra_branch_id' => $branch->id, 'ra_product_id' => $product->id];
    DB::table('ra_stocks')->insertOrIgnore($stockKey + ['quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('ra_stocks')->where($stockKey)->increment('quantity', 1, ['updated_at' => now()]);
    DB::table('ra_stock_movements')->insert($stockKey + [
     'user_id' => $r->user()->id, 'quantity_change' => 1, 'reason' => 'purchase', 'serial' => $serial,
     'created_at' => now(), 'updated_at' => now(),
    ]);
    }
    $intakeId=DB::table('ra_catalog_buy_intakes')->insertGetId([
     'ra_shop_id' => $shop, 'ra_branch_id' => $branch->id, 'product_id' => $product->id,
     'customer_id' => $customerId, 'created_by' => $r->user()->id, 'serial_unit_id' => $unit,
     'imei_serial' => $serial, 'acquisition_pence' => $purchasePence,
     'trade_valuation_id' => $rate->id ?? null, 'trade_condition_name' => $rate->condition_name ?? null,
     'payment_method' => $d['payment_method'], 'status' => $holdForReview ? 'pending_verification' : 'recorded',
     'notes' => $d['notes'] ?? null, 'created_at' => now(), 'updated_at' => now(),
    ]);
    if ($holdForReview) {
     DB::table('ra_buyback_release_evidence')->insert([
      'ra_catalog_buy_intake_id'=>$intakeId,'ra_shop_id'=>$shop,'ra_branch_id'=>$branch->id,
      'ra_serial_unit_id'=>$unit,'intake_actor_id'=>$r->user()->id,
      'seller_ownership_declared'=>true,'seller_declaration_reference'=>trim($d['seller_declaration_reference']),
      'status'=>'pending','created_at'=>now(),'updated_at'=>now(),
     ]);
    }
   }, 3);
  } catch (ValidationException $exception) {
   if ($newCustomer && isset($exception->errors()['duplicate_review']) && !$r->expectsJson()) {
    // Offer explicit selection, including matches past the normal 300-customer list.
    $review = $records->review($r, $contact);
    return redirect()->route('ra.catalog.index', ['tab' => 'intakes'])->withInput()
     ->withErrors(['customer_id' => 'The phone or email matches an existing customer. Select the correct customer below.'])
     ->with('buyback_match_ids', array_map(fn ($match) => $match['customer']->id, $review['matches']));
   }
   throw $exception;
  }
  return redirect()->route('ra.catalog.index', ['tab' => 'intakes'])
   ->with('seller_id_for', \App\Services\RaSellerIds::on($shop) ? $intakeId : null)->with('message', config('ra_buyback.hold_until_verified', false)
    ? 'Customer buyback recorded for verification. Device is NOT available for sale.'
    : 'Customer buyback recorded and serialised unit added to branch stock.');
 }

 // V1.9.2: tenant-scoped catalogue management. Never remove stock or transactional history.
 public function updateCategory(Request $r,int $id){
  $shop=$this->shop($r,true);$category=$this->scoped('ra_catalog_categories',$shop,$id,false);
  $d=$r->validate(['name'=>'required|string|max:120','parent_id'=>'present|nullable|integer','image'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:3072']);
  if(DB::table('ra_category_junk')->where('ra_shop_id',$shop)->where('category_id',$id)->exists())throw ValidationException::withMessages(['category'=>'Restore this category from Junk before editing.']);
  $parent=$this->scoped('ra_catalog_categories',$shop,$d['parent_id']??null);
  if($parent && (!$parent->active || DB::table('ra_category_junk')->where('ra_shop_id',$shop)->where('category_id',$parent->id)->exists()))throw ValidationException::withMessages(['parent_id'=>'Restore the parent category before selecting it.']);
  if($parent && ($parent->parent_id!==null || $parent->id===$category->id))throw ValidationException::withMessages(['parent_id'=>'Choose a different active top-level parent from this shop. This prevents circular category relationships.']);
  if($parent && DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('parent_id',$id)->exists())throw ValidationException::withMessages(['parent_id'=>'Move child categories before changing this category into a subcategory.']);
  if((mb_strtolower(trim($d['name'])) !== mb_strtolower(trim($category->name)) || (int)($parent->id??0) !== (int)($category->parent_id??0)) && DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('parent_id',$parent->id??null)->where('id','!=',$id)->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($d['name']))])->exists())throw ValidationException::withMessages(['name'=>'A category with this name already exists under the selected parent.']);
  DB::transaction(function()use($shop,$id,$d,$parent){
   DB::table('ra_catalog_categories')->where('id',$id)->where('ra_shop_id',$shop)->update(['name'=>trim($d['name']),'parent_id'=>$parent->id??null,'updated_at'=>now()]);
   DB::table('ra_products')->where('ra_shop_id',$shop)->whereIn('id',DB::table('ra_catalog_product_details')->where('ra_shop_id',$shop)->where('category_id',$id)->select('product_id'))->update(['category'=>trim($d['name']),'updated_at'=>now()]);
  },3);
  \App\Http\Controllers\RaCatalogueMediaController::storeOptional($r,$shop,'category',$id);return redirect()->route('ra.category.manager')->with('message','Saved category: '.trim($d['name']).' — Parent: '.($parent ? $parent->name.' (#'.$parent->id.')' : 'Top level').'.');
 }
 public function deleteCategory(Request $r,int $id){
  if(\Illuminate\Support\Facades\Schema::hasTable('ra_category_junk'))throw ValidationException::withMessages(['category'=>'Use Category Junk and owner-only Permanent Delete instead of legacy direct deletion.']);
  $shop=$this->shop($r,true);$category=$this->scoped('ra_catalog_categories',$shop,$id,false);
  $used=DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('parent_id',$id)->exists()
   || DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('category_id',$id)->exists()
   || DB::table('ra_catalog_product_details')->where('ra_shop_id',$shop)->where('category_id',$id)->exists();
  if($used)throw ValidationException::withMessages(['category'=>'Category is in use. Move or archive linked records before deletion.']);
  DB::table('ra_catalog_categories')->where('ra_shop_id',$shop)->where('id',$id)->delete();return redirect()->route('ra.catalog.index',['tab'=>'manage'])->with('message','Unused category deleted.');
 }
 public function updateDevice(Request $r,int $id){
  $device=$this->scoped('ra_catalog_devices',$this->shop($r,true),$id,false);
  return redirect()->route('ra.catalog2.library',['section'=>'models','type'=>$device->device_type_id,'brand'=>$device->device_brand_id,'model'=>$id],303);
 }
 public function deleteDevice(Request $r,int $id){
  $shop=$this->shop($r,true);
  DB::transaction(function()use($shop,$id){
   app(RaTradeConditions::class)->guardCatalogueRemoval($shop,'model',$id,'device');
   \App\Services\ShopRepairQuotations::guardModelRemoval($shop,$id);
   $this->scoped('ra_catalog_devices',$shop,$id,false);
   $used=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('device_id',$id)->exists()
      || DB::table('ra_catalog_repair_types')->where('ra_shop_id',$shop)->where('device_id',$id)->exists()
      || DB::table('ra_catalog_product_details')->where('ra_shop_id',$shop)->where('device_id',$id)->exists();
   if($used)throw ValidationException::withMessages(['device'=>'Device has repair services or products. It cannot be deleted.']);
   DB::table('ra_catalog_devices')->where('ra_shop_id',$shop)->where('id',$id)->delete();
  },3);
  return redirect()->route('ra.catalog.index',['tab'=>'manage'])->with('message','Unused device deleted.');
 }
 public function updateRepair(Request $r,int $id){
  $shop=$this->shop($r,true);$repair=$this->scoped('ra_catalog_repair_types',$shop,$id,false);
  $device=$this->scoped('ra_catalog_devices',$shop,(int)$repair->device_id,false);
  $d=$r->validate(['name'=>'required|string|max:160','category_id'=>'nullable|integer','price'=>'required|numeric|min:0|max:100000']);$name=trim($d['name']);
  $categoryId=array_key_exists('category_id',$d) ? ($this->sharedActiveCategory($shop,$d['category_id'])->id??null) : $repair->category_id;
  if(DB::table('ra_catalog_repair_types')->where('ra_shop_id',$shop)->where('device_id',$device->id)->where('name',$name)->where('id','!=',$id)->exists())throw ValidationException::withMessages(['name'=>'Repair type already exists for this device.']);
  DB::transaction(function()use($shop,$repair,$device,$name,$d,$id,$categoryId){
   $oldKey=Identity::key($repair->name);$newKey=Identity::key($name);
   DB::table('ra_catalog_repair_types')->where('ra_shop_id',$shop)->where('id',$id)->update(['name'=>$name,'category_id'=>$categoryId,'price_pence'=>$this->money($d['price']),'updated_at'=>now()]);
   $visibility=[];
   if($oldKey!==$newKey){
    $source=Identity::query($shop,$device,$repair->name);
    $old=(clone $source)->lockForUpdate()->first();
    if ($old) {
     $target=Identity::query($shop,$device,$name)->lockForUpdate()->first();
     if ($target && $target->is_active && $target->id!==$old->id) throw ValidationException::withMessages(['name'=>'A counter service already has this name for the selected device.']);
     $visibility=['publish_website'=>(bool)$old->publish_website];
     $source->update(['is_active'=>0,'updated_at'=>now()]);
    }
   }
   Identity::save($shop,$device,$name,['category_id'=>$categoryId,'price_pence'=>$this->money($d['price']),'is_active'=>1]+$visibility);
  });return redirect()->route('ra.catalog2.repairs')->with('message','Repair price and counter service updated.');
 }
 public function repairWebsiteVisibility(Request $request, int $id)
 {
     $shop=$this->shop($request,true);
     $input=$request->validate(['publish_website'=>'required|boolean']);
     $service=DB::table('ra_repair_services')->where('ra_shop_id',$shop)->where('id',$id);
     DB::transaction(function() use($service,$input) {
         abort_unless((clone $service)->lockForUpdate()->first(),404);
         $service->update(['publish_website'=>(bool)$input['publish_website'],'updated_at'=>now()]);
     },3);
     return redirect()->route('ra.catalog2.repairs')->with('message','Website visibility updated.');
 }
 public function deleteRepair(Request $r,int $id){
  $shop=$this->shop($r,true);$repair=$this->scoped('ra_catalog_repair_types',$shop,$id,false);$device=$this->scoped('ra_catalog_devices',$shop,(int)$repair->device_id,false);
  DB::transaction(function()use($shop,$id,$repair,$device){
   Identity::query($shop,$device,$repair->name)->update(['is_active'=>0,'updated_at'=>now()]);
   DB::table('ra_catalog_repair_types')->where('ra_shop_id',$shop)->where('id',$id)->delete();
  });return redirect()->route('ra.catalog2.repairs')->with('message','Repair type removed from new counter bookings. Historical tickets remain unchanged.');
 }
 public function deleteProduct(Request $r,int $id){
  $shop=$this->shop($r,true);$this->scoped('ra_products',$shop,$id,false);
  DB::table('ra_products')->where('id',$id)->where('ra_shop_id',$shop)->update(['is_active'=>0,'publish_website'=>false,'updated_at'=>now()]);
  return redirect()->route('ra.catalog.index',['tab'=>'manage'])->with('message','Product archived. Inventory and history were retained.');
 }

}
