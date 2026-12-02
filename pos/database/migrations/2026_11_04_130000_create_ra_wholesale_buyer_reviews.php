<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  if(Schema::hasTable('ra_wholesale_buyer_reviews'))return;
  Schema::create('ra_wholesale_buyer_reviews',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('order_request_id')->unique();$t->unsignedBigInteger('buyer_shop_id');$t->unsignedBigInteger('supplier_shop_id');
   $t->unsignedBigInteger('product_id');$t->unsignedBigInteger('submitted_by');$t->unsignedTinyInteger('rating');$t->text('feedback');
   $t->string('status',24)->default('pending');$t->unsignedBigInteger('moderated_by')->nullable();$t->text('moderator_note')->nullable();$t->timestamp('moderated_at')->nullable();
   $t->timestamps();$t->index(['supplier_shop_id','status']);$t->index(['buyer_shop_id','status']);
  });
 }
 public function down():void {Schema::dropIfExists('ra_wholesale_buyer_reviews');}
};
