<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  if (!Schema::hasTable('ra_wholesale_fee_estimates')) Schema::create('ra_wholesale_fee_estimates',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('order_request_id')->unique();$t->unsignedBigInteger('buyer_shop_id');$t->unsignedBigInteger('supplier_shop_id');
   $t->decimal('indicative_base',13,2);$t->unsignedInteger('rate_basis_points');$t->decimal('indicative_fee',13,2);
   $t->string('status',24)->default('draft');$t->text('note');$t->unsignedBigInteger('created_by');$t->unsignedBigInteger('reviewed_by')->nullable();$t->timestamp('reviewed_at')->nullable();$t->timestamps();
   $t->index(['buyer_shop_id','status']);$t->index(['supplier_shop_id','status']);
  });
  if (!Schema::hasTable('ra_wholesale_fee_estimate_events')) Schema::create('ra_wholesale_fee_estimate_events',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('fee_estimate_id');$t->unsignedBigInteger('actor_user_id');$t->string('event_type',24);$t->string('from_status',24)->nullable();$t->string('to_status',24);$t->text('note')->nullable();$t->timestamps();$t->index(['fee_estimate_id','id']);
  });
 }
 public function down():void{Schema::dropIfExists('ra_wholesale_fee_estimate_events');Schema::dropIfExists('ra_wholesale_fee_estimates');}
};
