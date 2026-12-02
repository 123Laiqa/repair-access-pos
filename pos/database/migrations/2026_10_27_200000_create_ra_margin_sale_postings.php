<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_margin_sale_postings',function(Blueprint $t){
   $t->id(); $t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('ra_branch_id');
   $t->unsignedBigInteger('ra_sale_id');$t->unsignedBigInteger('ra_sale_line_id')->unique();
   $t->unsignedBigInteger('ra_margin_evidence_id')->unique();$t->string('serial',120);
   $t->unsignedBigInteger('purchase_pence');$t->unsignedBigInteger('sale_pence');
   $t->unsignedBigInteger('margin_pence');$t->unsignedBigInteger('vat_pence');
   $t->timestamps();$t->index(['ra_shop_id','ra_branch_id']);
  });
 }
 public function down(): void {Schema::dropIfExists('ra_margin_sale_postings');}
};
