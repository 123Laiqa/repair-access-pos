<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('ra_repair_invoice_allocations', function(Blueprint $t){
   $t->id();
   $t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');$t->unsignedBigInteger('ra_repair_id');
   $t->unsignedBigInteger('ra_repair_issued_invoice_id');$t->unsignedBigInteger('ra_repair_receipt_review_id');
   $t->unsignedBigInteger('allocated_by');$t->unsignedBigInteger('reviewed_by')->nullable();
   $t->unsignedBigInteger('amount_pence');$t->string('status',24)->default('pending_review');
   $t->string('evidence_note',500);$t->string('review_note',500)->nullable();$t->timestamp('reviewed_at')->nullable();$t->timestamps();
   $t->unique('ra_repair_receipt_review_id','ra_w110_receipt_once');
   $t->index(['ra_shop_id','ra_branch_id','ra_repair_id','id'],'ra_w110_repair_history');
   $t->foreign('ra_shop_id','ra_w110_shop_fk')->references('id')->on('ra_shops')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_branch_id','ra_w110_branch_fk')->references('id')->on('ra_branches')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_repair_id','ra_w110_repair_fk')->references('id')->on('ra_repairs')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_repair_issued_invoice_id','ra_w110_invoice_fk')->references('id')->on('ra_repair_issued_invoices')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_repair_receipt_review_id','ra_w110_receipt_fk')->references('id')->on('ra_repair_receipt_reviews')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('allocated_by','ra_w110_allocator_fk')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('reviewed_by','ra_w110_reviewer_fk')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
  });
 }
 public function down():void {Schema::dropIfExists('ra_repair_invoice_allocations');}
};
