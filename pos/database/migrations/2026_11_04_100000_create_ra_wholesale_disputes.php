<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {if(Schema::hasTable('ra_wholesale_disputes'))return;
 Schema::create('ra_wholesale_disputes',function(Blueprint $t){$t->id();$t->unsignedBigInteger('order_request_id')->unique();$t->unsignedBigInteger('buyer_shop_id');$t->unsignedBigInteger('supplier_shop_id');$t->unsignedBigInteger('requested_by');$t->string('reason',40);$t->text('buyer_note');$t->string('status',32)->default('open');$t->text('supplier_note')->nullable();$t->unsignedBigInteger('supplier_responded_by')->nullable();$t->timestamp('supplier_responded_at')->nullable();$t->string('admin_decision',32)->nullable();$t->text('admin_note')->nullable();$t->unsignedBigInteger('admin_decided_by')->nullable();$t->timestamp('admin_decided_at')->nullable();$t->timestamps();$t->index(['buyer_shop_id','status']);$t->index(['supplier_shop_id','status']);});}
 public function down():void {Schema::dropIfExists('ra_wholesale_disputes');}
};
