<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_supplier_rmas',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');$t->unsignedBigInteger('ra_purchase_order_id');$t->unsignedBigInteger('ra_purchase_order_line_id');$t->unsignedBigInteger('ra_product_id');$t->unsignedBigInteger('created_by');$t->unsignedBigInteger('approved_by')->nullable();$t->unsignedBigInteger('dispatched_by')->nullable();$t->string('status',24)->default('requested');$t->unsignedInteger('quantity');$t->string('serial',120)->nullable();$t->string('reason',1000);$t->string('supplier_reference',120)->nullable();$t->string('dispatch_reference',120)->nullable();$t->string('request_key',80);$t->string('dispatch_key',80)->nullable();$t->timestamp('approved_at')->nullable();$t->timestamp('rejected_at')->nullable();$t->timestamp('dispatched_at')->nullable();$t->timestamps();$t->unique(['ra_shop_id','request_key'],'ra_rma_request_unique');$t->unique(['ra_shop_id','dispatch_key'],'ra_rma_dispatch_unique');$t->index(['ra_shop_id','ra_branch_id','status']);$t->index(['ra_purchase_order_line_id','status']);
  });
 }
 public function down(): void {Schema::dropIfExists('ra_supplier_rmas');}
};
