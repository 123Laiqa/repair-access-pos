<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  if(Schema::hasTable('ra_wholesale_order_requests'))return;
  Schema::create('ra_wholesale_order_requests',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('buyer_shop_id');$t->unsignedBigInteger('supplier_shop_id');$t->unsignedBigInteger('product_id');
   $t->unsignedBigInteger('requested_by');$t->string('request_key',64);
   $t->unsignedInteger('quantity');$t->decimal('quoted_unit_price',10,2);$t->decimal('indicative_total',13,2);
   $t->string('status',24)->default('requested');$t->text('buyer_note')->nullable();$t->text('supplier_note')->nullable();
   $t->unsignedBigInteger('decided_by')->nullable();$t->timestamp('decided_at')->nullable();
   $t->unsignedBigInteger('cancelled_by')->nullable();$t->timestamp('cancelled_at')->nullable();
   $t->timestamps();$t->unique(['buyer_shop_id','request_key'],'w28_buyer_request_key_unique');
   $t->index(['buyer_shop_id','status']);$t->index(['supplier_shop_id','status']);$t->index(['product_id','created_at']);
  });
 }
 public function down(): void {Schema::dropIfExists('ra_wholesale_order_requests');}
};
