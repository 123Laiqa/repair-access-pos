<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {if(Schema::hasTable('ra_wholesale_intake_drafts'))return;
 Schema::create('ra_wholesale_intake_drafts',function(Blueprint $t){$t->id();$t->unsignedBigInteger('order_request_id')->unique();$t->unsignedBigInteger('buyer_shop_id');$t->unsignedBigInteger('supplier_shop_id');$t->unsignedBigInteger('product_id');$t->string('supplier_sku',120);$t->unsignedInteger('quantity');$t->string('status',32)->default('draft');$t->text('intake_note');$t->unsignedBigInteger('created_by');$t->timestamps();$t->index(['buyer_shop_id','status']);});}
 public function down():void {Schema::dropIfExists('ra_wholesale_intake_drafts');}
};
