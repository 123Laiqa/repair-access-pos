<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  if(!Schema::hasTable('ra_wholesale_cart_items'))Schema::create('ra_wholesale_cart_items',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('buyer_shop_id');$t->unsignedBigInteger('product_id');$t->unsignedInteger('quantity');$t->unsignedBigInteger('updated_by');$t->timestamps();
   $t->unique(['buyer_shop_id','product_id'],'w44_cart_buyer_product_unique');$t->index('product_id');
  });
  if(!Schema::hasTable('ra_wholesale_cart_batches'))Schema::create('ra_wholesale_cart_batches',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('buyer_shop_id');$t->unsignedBigInteger('submitted_by');$t->string('batch_key',64);$t->unsignedInteger('line_count');$t->unsignedInteger('supplier_count');$t->decimal('indicative_total',13,2);$t->timestamps();
   $t->unique(['buyer_shop_id','batch_key'],'w44_batch_buyer_key_unique');
  });
 }
 public function down(): void {Schema::dropIfExists('ra_wholesale_cart_batches');Schema::dropIfExists('ra_wholesale_cart_items');}
};
