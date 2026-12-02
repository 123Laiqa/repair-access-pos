<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  if(Schema::hasTable('ra_wholesale_stock_revisions'))return;
  Schema::create('ra_wholesale_stock_revisions',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('product_id');$t->unsignedBigInteger('supplier_shop_id');
   $t->unsignedBigInteger('changed_by');$t->unsignedInteger('previous_quantity');$t->unsignedInteger('new_quantity');
   $t->string('reason',300);$t->timestamps();$t->index(['product_id','id']);$t->index(['supplier_shop_id','id']);
  });
 }
 public function down():void{Schema::dropIfExists('ra_wholesale_stock_revisions');}
};
