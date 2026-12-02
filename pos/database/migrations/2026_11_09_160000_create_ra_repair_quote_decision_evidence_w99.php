<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('ra_repair_quote_decision_evidence',function(Blueprint $table){
   $table->id();$table->foreignId('ra_shop_id');$table->foreignId('ra_branch_id');$table->foreignId('ra_repair_id');$table->foreignId('ra_customer_id');$table->foreignId('recorded_by');$table->foreignId('reviewed_by')->nullable();
   $table->unsignedBigInteger('quote_snapshot_pence');$table->char('currency',3)->default('GBP');$table->string('decision',16);$table->string('channel',24);$table->string('evidence_reference',160);$table->text('evidence_note');$table->string('status',24)->default('pending_review');$table->string('review_note',500)->nullable();$table->timestamp('reviewed_at')->nullable();$table->timestamps();
   $table->unique(['ra_shop_id','evidence_reference'],'ra_w99_unique_shop_evidence_ref');$table->index(['ra_repair_id','status'],'ra_w99_repair_status');
   $table->foreign('ra_shop_id')->references('id')->on('ra_shops')->restrictOnDelete()->restrictOnUpdate();
   $table->foreign('ra_branch_id')->references('id')->on('ra_branches')->restrictOnDelete()->restrictOnUpdate();
   $table->foreign('ra_repair_id')->references('id')->on('ra_repairs')->restrictOnDelete()->restrictOnUpdate();
   $table->foreign('ra_customer_id')->references('id')->on('ra_customers')->restrictOnDelete()->restrictOnUpdate();
   $table->foreign('recorded_by')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
   $table->foreign('reviewed_by')->references('id')->on('users')->restrictOnDelete()->restrictOnUpdate();
  });
 }
 public function down():void{Schema::dropIfExists('ra_repair_quote_decision_evidence');}
};
