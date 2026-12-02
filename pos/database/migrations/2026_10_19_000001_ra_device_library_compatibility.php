<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('ra_device_types',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->string('name',100);$t->timestamps();$t->unique(['ra_shop_id','name'],'ra_dtype_shop_name');});
  Schema::create('ra_device_brands',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('device_type_id');$t->string('name',100);$t->timestamps();$t->unique(['ra_shop_id','device_type_id','name'],'ra_dbrand_unique');$t->foreign('device_type_id','ra_dbrand_type_fk')->references('id')->on('ra_device_types')->restrictOnDelete();});
  Schema::table('ra_catalog_devices',function(Blueprint $t){$t->unsignedBigInteger('device_type_id')->nullable();$t->unsignedBigInteger('device_brand_id')->nullable();$t->index(['ra_shop_id','device_type_id','device_brand_id'],'ra_dev_hierarchy_idx');});
  Schema::create('ra_accessory_model_links',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('product_id');$t->unsignedBigInteger('device_id');$t->timestamps();$t->unique(['product_id','device_id'],'ra_acc_model_unique');$t->index(['ra_shop_id','product_id']);$t->foreign('product_id','ra_acc_product_fk')->references('id')->on('ra_products')->cascadeOnDelete();$t->foreign('device_id','ra_acc_device_fk')->references('id')->on('ra_catalog_devices')->restrictOnDelete();});
  // Preserve original device IDs so repair prices, intake records and inventory retain their links.
  DB::table('ra_catalog_devices')->orderBy('id')->chunkById(100,function($devices){foreach($devices as $d){
   $type=trim((string)$d->device_type);if($type==='')$type='Unclassified';
   $brand=trim((string)$d->brand);if($brand==='')$brand='Unclassified';
   $typeId=DB::table('ra_device_types')->where('ra_shop_id',$d->ra_shop_id)->where('name',$type)->value('id');
   if(!$typeId)$typeId=DB::table('ra_device_types')->insertGetId(['ra_shop_id'=>$d->ra_shop_id,'name'=>$type,'created_at'=>now(),'updated_at'=>now()]);
   $brandId=DB::table('ra_device_brands')->where('ra_shop_id',$d->ra_shop_id)->where('device_type_id',$typeId)->where('name',$brand)->value('id');
   if(!$brandId)$brandId=DB::table('ra_device_brands')->insertGetId(['ra_shop_id'=>$d->ra_shop_id,'device_type_id'=>$typeId,'name'=>$brand,'created_at'=>now(),'updated_at'=>now()]);
   DB::table('ra_catalog_devices')->where('id',$d->id)->update(['device_type_id'=>$typeId,'device_brand_id'=>$brandId]);
  }});
 }
 public function down():void {
  Schema::dropIfExists('ra_accessory_model_links');
  Schema::table('ra_catalog_devices',function(Blueprint $t){$t->dropIndex('ra_dev_hierarchy_idx');$t->dropColumn(['device_type_id','device_brand_id']);});
  Schema::dropIfExists('ra_device_brands');Schema::dropIfExists('ra_device_types');
 }
};
