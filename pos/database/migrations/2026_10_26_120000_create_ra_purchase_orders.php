<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_po_suppliers',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->string('name',180);$t->string('email')->nullable();$t->string('phone',60)->nullable();$t->text('notes')->nullable();$t->timestamps();$t->index('ra_shop_id');});
  Schema::create('ra_purchase_orders',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');$t->unsignedBigInteger('ra_po_supplier_id');$t->unsignedBigInteger('created_by');$t->string('status',24)->default('draft');$t->string('reference',50);$t->text('notes')->nullable();$t->timestamp('submitted_at')->nullable();$t->timestamp('cancelled_at')->nullable();$t->timestamps();$t->unique(['ra_shop_id','reference']);$t->index(['ra_shop_id','ra_branch_id','status']);});
  Schema::create('ra_purchase_order_lines',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_purchase_order_id');$t->unsignedBigInteger('ra_product_id');$t->string('product_name',180);$t->string('sku',100);$t->unsignedInteger('quantity');$t->unsignedBigInteger('unit_cost_pence');$t->unsignedSmallInteger('vat_bps');$t->timestamps();$t->index('ra_purchase_order_id');});
 }
 public function down(): void {Schema::dropIfExists('ra_purchase_order_lines');Schema::dropIfExists('ra_purchase_orders');Schema::dropIfExists('ra_po_suppliers');}
};
