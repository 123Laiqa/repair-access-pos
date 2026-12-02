<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {Schema::create('ra_margin_evidence',function(Blueprint $t){
  $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
  $t->unsignedBigInteger('ra_product_id'); $t->unsignedBigInteger('ra_catalog_buy_intake_id')->nullable();
  $t->unsignedBigInteger('ra_sale_line_id')->nullable(); $t->string('serial',120)->nullable();
  $t->string('supplier_type',32); $t->string('purchase_reference',120); $t->date('purchase_date');
  $t->unsignedBigInteger('purchase_pence'); $t->unsignedBigInteger('proposed_sale_pence')->nullable();
  $t->string('eligibility_status',24)->default('pending_review'); $t->text('notes')->nullable();
  $t->unsignedBigInteger('created_by'); $t->timestamps();
  $t->index(['ra_shop_id','ra_branch_id']); $t->unique(['ra_shop_id','ra_catalog_buy_intake_id'],'ra_margin_intake_once');
  $t->unique(['ra_shop_id','ra_sale_line_id'],'ra_margin_line_once');
 });}
 public function down(): void {Schema::dropIfExists('ra_margin_evidence');}
};
