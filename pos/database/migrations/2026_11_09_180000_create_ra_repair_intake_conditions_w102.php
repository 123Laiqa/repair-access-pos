<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void{Schema::create('ra_repair_intake_conditions',function(Blueprint $t){
  $t->id();$t->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();$t->foreignId('ra_branch_id')->constrained('ra_branches')->restrictOnDelete();$t->foreignId('ra_repair_id')->constrained('ra_repairs')->restrictOnDelete();$t->foreignId('ra_customer_id')->constrained('ra_customers')->restrictOnDelete();$t->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
  $t->string('screen_condition',24);$t->string('housing_condition',24);$t->string('power_status',24);$t->string('included_items',500);$t->text('condition_notes');$t->string('ack_reference',160)->nullable();$t->timestamps();
  $t->unique('ra_repair_id','ra_w102_one_intake_per_repair');$t->index(['ra_shop_id','ra_branch_id'],'ra_w102_scope');
 });}
 public function down():void{Schema::dropIfExists('ra_repair_intake_conditions');}
};
