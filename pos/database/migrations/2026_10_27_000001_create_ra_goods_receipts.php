<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_goods_receipts',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');$t->unsignedBigInteger('ra_purchase_order_id');$t->unsignedBigInteger('ra_purchase_order_line_id');$t->unsignedBigInteger('ra_product_id');$t->unsignedBigInteger('received_by');$t->unsignedInteger('quantity');$t->string('serial',120)->nullable();$t->string('idempotency_key',80);$t->timestamps();$t->unique(['ra_shop_id','idempotency_key']);$t->index(['ra_purchase_order_line_id','ra_shop_id']);});
 }
 public function down(): void {Schema::dropIfExists('ra_goods_receipts');}
};
