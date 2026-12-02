<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  if(Schema::hasTable('ra_wholesale_price_tiers'))return;
  Schema::create('ra_wholesale_price_tiers',function(Blueprint $t){
   $t->id(); $t->unsignedBigInteger('ra_wholesale_product_id'); $t->unsignedBigInteger('ra_shop_id');
   $t->unsignedInteger('min_quantity'); $t->decimal('unit_price',10,2);
   $t->string('status',24)->default('pending'); $t->unsignedBigInteger('submitted_by');
   $t->unsignedBigInteger('reviewed_by')->nullable(); $t->text('review_note')->nullable(); $t->timestamp('reviewed_at')->nullable();$t->timestamps();
   $t->unique(['ra_wholesale_product_id','min_quantity'],'ra_w31_product_qty_unique');
   $t->index(['ra_shop_id','status']);
  });
 }
 public function down(): void {Schema::dropIfExists('ra_wholesale_price_tiers');}
};
