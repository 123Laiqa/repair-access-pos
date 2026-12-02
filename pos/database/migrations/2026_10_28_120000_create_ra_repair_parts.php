<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_repair_parts',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');$t->unsignedBigInteger('ra_repair_id');$t->unsignedBigInteger('ra_product_id');
   $t->unsignedInteger('quantity');$t->unsignedBigInteger('unit_cost_pence');$t->unsignedBigInteger('movement_id');$t->string('request_key',100);$t->unsignedBigInteger('user_id');$t->timestamps();
   $t->unique(['ra_shop_id','request_key']);$t->unique('movement_id');$t->index(['ra_shop_id','ra_repair_id']);
  });
 }
 public function down(): void { Schema::dropIfExists('ra_repair_parts'); }
};
