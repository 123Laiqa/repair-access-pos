<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_repair_invoice_drafts',function(Blueprint $t){
   $t->id();
   $t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');
   $t->unsignedBigInteger('ra_repair_id');$t->unsignedBigInteger('ra_customer_id');
   $t->unsignedBigInteger('created_by');
   $t->unsignedBigInteger('quote_snapshot_pence');
   $t->char('currency',3)->default('GBP');
   $t->string('status',24)->default('draft_unapproved');
   $t->timestamp('quote_snapshotted_at');
   $t->timestamps();
   $t->unique('ra_repair_id','ra_w94_one_invoice_draft_per_repair');
   $t->index(['ra_shop_id','ra_branch_id'],'ra_w94_shop_branch_index');
   $t->foreign('ra_shop_id')->references('id')->on('ra_shops')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_branch_id')->references('id')->on('ra_branches')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_repair_id')->references('id')->on('ra_repairs')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_customer_id')->references('id')->on('ra_customers')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('created_by')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
  });
 }
 public function down(): void { Schema::dropIfExists('ra_repair_invoice_drafts'); }
};
