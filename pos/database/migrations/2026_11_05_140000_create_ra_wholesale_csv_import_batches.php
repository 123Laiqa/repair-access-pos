<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  if(Schema::hasTable('ra_wholesale_csv_import_batches'))return;
  Schema::create('ra_wholesale_csv_import_batches',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('supplier_shop_id');$t->unsignedBigInteger('imported_by');$t->char('token_hash',64)->unique();$t->unsignedSmallInteger('row_count');$t->string('reason',220);$t->timestamps();$t->index(['supplier_shop_id','id']);
  });
 }
 public function down():void {Schema::dropIfExists('ra_wholesale_csv_import_batches');}
};
