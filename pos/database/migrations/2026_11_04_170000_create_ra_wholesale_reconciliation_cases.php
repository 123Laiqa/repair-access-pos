<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  if(!Schema::hasTable('ra_wholesale_reconciliation_cases')) Schema::create('ra_wholesale_reconciliation_cases',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('fee_estimate_id')->unique();$t->unsignedBigInteger('order_request_id');$t->unsignedBigInteger('buyer_shop_id');$t->unsignedBigInteger('supplier_shop_id');
   $t->string('status',32)->default('evidence_pending');$t->string('external_reference',120)->nullable();$t->text('evidence_note')->nullable();$t->text('decision_note')->nullable();
   $t->unsignedBigInteger('created_by');$t->unsignedBigInteger('last_updated_by');$t->timestamp('closed_at')->nullable();$t->timestamps();$t->index(['buyer_shop_id','status']);$t->index(['supplier_shop_id','status']);
  });
  if(!Schema::hasTable('ra_wholesale_reconciliation_events')) Schema::create('ra_wholesale_reconciliation_events',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('case_id');$t->unsignedBigInteger('actor_user_id');$t->string('event_type',35);$t->string('from_status',35)->nullable();$t->string('to_status',35);$t->text('note');$t->timestamps();$t->index(['case_id','id']);
  });
 }
 public function down():void{Schema::dropIfExists('ra_wholesale_reconciliation_events');Schema::dropIfExists('ra_wholesale_reconciliation_cases');}
};
