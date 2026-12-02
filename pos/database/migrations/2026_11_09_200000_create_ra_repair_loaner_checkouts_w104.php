<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::create('ra_repair_loaner_checkouts',function(Blueprint $t){
 $t->id();$t->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();$t->foreignId('ra_branch_id')->constrained('ra_branches')->restrictOnDelete();$t->foreignId('ra_repair_id')->constrained('ra_repairs')->restrictOnDelete();$t->foreignId('ra_customer_id')->constrained('ra_customers')->restrictOnDelete();$t->foreignId('issued_by')->constrained('users')->restrictOnDelete();$t->foreignId('returned_by')->nullable()->constrained('users')->restrictOnDelete();
 $t->string('asset_tag',100);$t->string('device_description',240);$t->text('checkout_condition');$t->string('agreement_reference',160);$t->date('due_date');$t->timestamp('checked_out_at');$t->string('status',20)->default('out');$t->unsignedTinyInteger('active_slot')->nullable()->default(1);$t->text('return_condition')->nullable();$t->string('return_reference',160)->nullable();$t->timestamp('returned_at')->nullable();$t->timestamps();
 $t->unique(['ra_shop_id','asset_tag','active_slot'],'ra_w104_asset_one_active');$t->index(['ra_shop_id','ra_branch_id','ra_repair_id'],'ra_w104_repair_scope');$t->index(['ra_shop_id','status','due_date'],'ra_w104_due_status');
 });}
 public function down():void {Schema::dropIfExists('ra_repair_loaner_checkouts');}
};
