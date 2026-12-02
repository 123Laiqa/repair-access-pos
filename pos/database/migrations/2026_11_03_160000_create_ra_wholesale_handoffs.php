<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  if(Schema::hasTable('ra_wholesale_handoffs'))return;
  Schema::create('ra_wholesale_handoffs',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('order_request_id')->unique();
   $t->unsignedBigInteger('buyer_shop_id');$t->unsignedBigInteger('supplier_shop_id');
   $t->string('status',36)->default('preparing');
   $t->string('carrier',100)->nullable();$t->string('tracking_reference',150)->nullable();
   $t->text('supplier_note')->nullable();$t->unsignedBigInteger('last_updated_by');
   $t->timestamp('dispatched_at')->nullable();$t->unsignedBigInteger('received_by')->nullable();$t->timestamp('received_at')->nullable();
   $t->timestamps();$t->index(['supplier_shop_id','status']);$t->index(['buyer_shop_id','status']);
  });
 }
 public function down(): void {Schema::dropIfExists('ra_wholesale_handoffs');}
};
