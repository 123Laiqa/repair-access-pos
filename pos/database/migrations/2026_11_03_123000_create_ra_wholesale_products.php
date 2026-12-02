<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  if(Schema::hasTable('ra_wholesale_products')) return;
  Schema::create('ra_wholesale_products',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('submitted_by');
   $t->string('sku',70);$t->string('name',180);$t->string('category',24);
   $t->text('description')->nullable();$t->decimal('unit_price',10,2);
   $t->unsignedInteger('min_order_quantity');$t->unsignedInteger('available_quantity');$t->unsignedSmallInteger('lead_time_days');
   $t->string('status',24)->default('pending');$t->text('review_note')->nullable();
   $t->unsignedBigInteger('reviewed_by')->nullable();$t->timestamp('reviewed_at')->nullable();
   $t->timestamps();$t->unique(['ra_shop_id','sku']);$t->index(['status','category','created_at']);
  });
 }
 public function down(): void {Schema::dropIfExists('ra_wholesale_products');}
};
