<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  if(Schema::hasTable('ra_wholesale_listing_visibility_audits'))return;
  Schema::create('ra_wholesale_listing_visibility_audits',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('product_id');$t->unsignedBigInteger('supplier_shop_id');$t->unsignedBigInteger('changed_by');
   $t->string('old_status',24);$t->string('new_status',24);$t->string('reason',500);$t->timestamps();
   $t->index(['supplier_shop_id','created_at'],'ra_w61_shop_time_idx');$t->index('product_id','ra_w61_product_idx');
  });
 }
 public function down(): void {Schema::dropIfExists('ra_wholesale_listing_visibility_audits');}
};
