<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_repair_charge_authorizations',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');
   $t->unsignedBigInteger('ra_repair_id');$t->unsignedBigInteger('ra_repair_invoice_draft_id');
   $t->unsignedBigInteger('authorized_by');$t->timestamp('authorized_at');$t->timestamps();
   $t->unique('ra_repair_id','ra_w95_unique_charge_authorization_repair');
   $t->unique('ra_repair_invoice_draft_id','ra_w95_unique_charge_authorization_draft');
   $t->index(['ra_shop_id','ra_branch_id'],'ra_w95_charge_scope_idx');
   $t->foreign('ra_shop_id')->references('id')->on('ra_shops')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_branch_id')->references('id')->on('ra_branches')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_repair_id')->references('id')->on('ra_repairs')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_repair_invoice_draft_id','ra_w95_charge_draft_fk')->references('id')->on('ra_repair_invoice_drafts')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('authorized_by')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
  });
  Schema::create('ra_repair_receipt_reviews',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');
   $t->unsignedBigInteger('ra_repair_id');$t->unsignedBigInteger('ra_repair_charge_authorization_id');
   $t->unsignedBigInteger('recorded_by');$t->unsignedBigInteger('reviewed_by')->nullable();
   $t->unsignedBigInteger('amount_pence');$t->string('payment_method',24);$t->string('evidence_reference',160);
   $t->string('status',24)->default('pending_review');$t->string('review_decision_note',255)->nullable();
   $t->timestamp('reviewed_at')->nullable();$t->timestamps();
   $t->unique(['ra_shop_id','evidence_reference'],'ra_w95_unique_shop_receipt_ref');
   $t->index(['ra_repair_id','status'],'ra_w95_receipt_repair_status');
   $t->foreign('ra_shop_id')->references('id')->on('ra_shops')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_branch_id')->references('id')->on('ra_branches')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_repair_id')->references('id')->on('ra_repairs')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_repair_charge_authorization_id','ra_w95_receipt_auth_fk')->references('id')->on('ra_repair_charge_authorizations')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('recorded_by')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('reviewed_by')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
  });
 }
 public function down(): void { Schema::dropIfExists('ra_repair_receipt_reviews');Schema::dropIfExists('ra_repair_charge_authorizations'); }
};
