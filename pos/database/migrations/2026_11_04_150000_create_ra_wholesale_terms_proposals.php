<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  if(Schema::hasTable('ra_wholesale_terms_proposals'))return;
  Schema::create('ra_wholesale_terms_proposals',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('order_request_id')->unique();$t->unsignedBigInteger('buyer_shop_id');$t->unsignedBigInteger('supplier_shop_id');
   $t->string('payment_method',24);$t->string('payment_timing',24);$t->text('supplier_note');
   $t->string('status',28)->default('proposed');$t->unsignedBigInteger('proposed_by');$t->timestamp('proposed_at');
   $t->unsignedBigInteger('acknowledged_by')->nullable();$t->timestamp('acknowledged_at')->nullable();
   $t->text('buyer_note')->nullable();$t->timestamps();$t->index(['buyer_shop_id','status']);$t->index(['supplier_shop_id','status']);
  });
 }
 public function down(): void { Schema::dropIfExists('ra_wholesale_terms_proposals'); }
};
