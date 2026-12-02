<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  if (Schema::hasTable('ra_repair_collection_identity_checks')) return;
  Schema::create('ra_repair_collection_identity_checks', function(Blueprint $t){
   $t->id();
   $t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');$t->unsignedBigInteger('ra_repair_id');
   $t->unsignedBigInteger('recorded_by');$t->unsignedBigInteger('reviewed_by')->nullable();
   $t->string('recipient_name',160);$t->string('recipient_relation',32);
   $t->string('verification_method',32);$t->string('evidence_reference',160);
   $t->text('notes');$t->string('status',24)->default('pending_review');
   $t->string('decision_note',500)->nullable();$t->timestamp('reviewed_at')->nullable();$t->timestamps();
   $t->index(['ra_shop_id','ra_branch_id','ra_repair_id','id'],'ra_w108_history');
   $t->unique(['ra_shop_id','evidence_reference'],'ra_w108_reference_unique');
   $t->foreign('ra_shop_id','ra_w108_shop_fk')->references('id')->on('ra_shops')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_branch_id','ra_w108_branch_fk')->references('id')->on('ra_branches')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('ra_repair_id','ra_w108_repair_fk')->references('id')->on('ra_repairs')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('recorded_by','ra_w108_recorder_fk')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
   $t->foreign('reviewed_by','ra_w108_reviewer_fk')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
  });
 }
 public function down(): void { Schema::dropIfExists('ra_repair_collection_identity_checks'); }
};
