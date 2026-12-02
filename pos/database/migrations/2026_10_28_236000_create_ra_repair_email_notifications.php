<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  if (!Schema::hasTable('ra_repair_email_preferences')) Schema::create('ra_repair_email_preferences',function(Blueprint $t){
   $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
   $t->unsignedBigInteger('ra_repair_id')->unique(); $t->unsignedBigInteger('ra_customer_id');
   $t->string('recipient_email',254); $t->boolean('enabled')->default(false);
   $t->unsignedBigInteger('last_event_id')->default(0); $t->unsignedBigInteger('consent_recorded_by')->nullable();
   $t->timestamp('consent_at')->nullable(); $t->timestamps();
   $t->index(['ra_shop_id','ra_branch_id','enabled'],'ra_rep_email_pref_scope_idx');
  });
  if (!Schema::hasTable('ra_repair_email_outbox')) Schema::create('ra_repair_email_outbox',function(Blueprint $t){
   $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
   $t->unsignedBigInteger('ra_repair_id'); $t->unsignedBigInteger('ra_repair_event_id');
   $t->string('recipient_email',254); $t->string('subject',200); $t->text('body');
   $t->string('status',20)->default('pending'); $t->unsignedSmallInteger('attempts')->default(0);
   $t->text('last_error')->nullable(); $t->timestamp('sent_at')->nullable(); $t->timestamps();
   $t->unique('ra_repair_event_id','ra_rep_email_event_uq'); $t->index(['status','id'],'ra_rep_email_status_idx'); $t->index(['ra_shop_id','ra_branch_id'],'ra_rep_email_scope_idx');
  });
 }
 public function down(): void { Schema::dropIfExists('ra_repair_email_outbox'); Schema::dropIfExists('ra_repair_email_preferences'); }
};
