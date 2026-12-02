<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::create('ra_branch_tax_settings',function(Blueprint $t){
  $t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id')->unique();
  $t->string('vat_registration_status',24)->default('pending_review');$t->string('vat_number',32)->nullable();
  $t->decimal('default_vat_rate',5,2)->default(20);$t->string('tax_treatment',32)->default('pending_review');
  $t->text('notes')->nullable();$t->timestamps();$t->index('ra_shop_id');
 });}
 public function down():void {Schema::dropIfExists('ra_branch_tax_settings');}
};
