<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_buyback_release_evidence',function(Blueprint $t){
   $t->id();
   $t->unsignedBigInteger('ra_catalog_buy_intake_id')->unique();
   $t->unsignedBigInteger('ra_shop_id');
   $t->unsignedBigInteger('ra_branch_id');
   $t->unsignedBigInteger('ra_serial_unit_id');
   $t->unsignedBigInteger('intake_actor_id');
   $t->boolean('seller_ownership_declared');
   $t->string('seller_declaration_reference',160);
   $t->string('payout_evidence_reference',160)->nullable();
   $t->string('payout_review_note',500)->nullable();
   $t->unsignedBigInteger('reviewed_by')->nullable();
   $t->timestamp('reviewed_at')->nullable();
   $t->string('status',32)->default('pending');
   $t->timestamps();
   $t->index(['ra_shop_id','ra_branch_id','status'],'ra_buyback_ev_scope');
  });
 }
 public function down(): void {throw new RuntimeException('Buyback evidence history must be retained');}
};
