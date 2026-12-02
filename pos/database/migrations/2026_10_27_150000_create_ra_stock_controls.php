<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_stock_thresholds',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');$t->unsignedBigInteger('ra_product_id');$t->unsignedInteger('minimum_quantity')->default(0);$t->timestamps();$t->unique(['ra_branch_id','ra_product_id'],'ra_threshold_branch_product_uq');});
  Schema::create('ra_stock_counts',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');$t->unsignedBigInteger('ra_product_id');$t->unsignedBigInteger('created_by');$t->unsignedInteger('expected_quantity');$t->unsignedInteger('counted_quantity');$t->integer('variance');$t->string('status',20)->default('draft');$t->string('reason',250)->nullable();$t->timestamp('posted_at')->nullable();$t->timestamps();$t->index(['ra_shop_id','ra_branch_id']);});
  Schema::create('ra_stock_transfers',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('source_branch_id');$t->unsignedBigInteger('destination_branch_id');$t->unsignedBigInteger('ra_product_id');$t->unsignedBigInteger('created_by');$t->unsignedInteger('quantity');$t->string('status',24)->default('draft');$t->text('serials_json')->nullable();$t->timestamp('dispatched_at')->nullable();$t->timestamp('received_at')->nullable();$t->timestamps();$t->index(['ra_shop_id','status']);});
 }
 public function down(): void {Schema::dropIfExists('ra_stock_transfers');Schema::dropIfExists('ra_stock_counts');Schema::dropIfExists('ra_stock_thresholds');}
};
