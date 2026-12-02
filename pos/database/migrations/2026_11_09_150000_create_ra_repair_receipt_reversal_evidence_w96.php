<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('ra_repair_receipt_reversal_evidence',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');$t->unsignedBigInteger('ra_repair_id');
   $t->unsignedBigInteger('ra_repair_receipt_review_id');$t->unsignedBigInteger('requested_by');$t->unsignedBigInteger('reviewed_by')->nullable();
   $t->unsignedBigInteger('amount_pence');$t->string('reversal_type',24);$t->string('evidence_reference',160);
   $t->text('reason');$t->string('status',32)->default('pending_review');$t->string('review_note',255)->nullable();$t->timestamp('reviewed_at')->nullable();$t->timestamps();
   $t->unique('ra_repair_receipt_review_id','ra_w96_one_reversal_per_receipt');
   $t->unique(['ra_shop_id','evidence_reference'],'ra_w96_unique_shop_reversal_ref');
   $t->index(['ra_repair_id','status'],'ra_w96_repair_status_idx');
   $t->foreign('ra_shop_id')->references('id')->on('ra_shops')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_branch_id')->references('id')->on('ra_branches')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_repair_id')->references('id')->on('ra_repairs')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_repair_receipt_review_id','ra_w96_receipt_fk')->references('id')->on('ra_repair_receipt_reviews')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('requested_by')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('reviewed_by')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
  });
 }
 public function down():void {Schema::dropIfExists('ra_repair_receipt_reversal_evidence');}
};
