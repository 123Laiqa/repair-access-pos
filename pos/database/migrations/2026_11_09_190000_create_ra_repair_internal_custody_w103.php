<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::create('ra_repair_internal_custody',function(Blueprint $t){
  $t->id();$t->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();$t->foreignId('ra_branch_id')->constrained('ra_branches')->restrictOnDelete();$t->foreignId('ra_repair_id')->constrained('ra_repairs')->restrictOnDelete();$t->foreignId('requested_by')->constrained('users')->restrictOnDelete();$t->foreignId('recipient_user_id')->constrained('users')->restrictOnDelete();
  $t->string('handoff_reference',160);$t->text('handoff_note');$t->string('status',20)->default('pending');$t->string('decision_note',1000)->nullable();$t->timestamp('decided_at')->nullable();$t->timestamps();
  $t->index(['ra_shop_id','ra_branch_id','ra_repair_id'],'ra_w103_scope');$t->index(['ra_repair_id','status'],'ra_w103_status');
 });}
 public function down():void {Schema::dropIfExists('ra_repair_internal_custody');}
};
