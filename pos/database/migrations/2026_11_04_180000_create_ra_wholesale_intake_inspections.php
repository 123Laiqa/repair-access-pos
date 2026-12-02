<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {if(Schema::hasTable('ra_wholesale_intake_inspections'))return;
 Schema::create('ra_wholesale_intake_inspections',function(Blueprint $t){$t->id();$t->unsignedBigInteger('intake_draft_id')->unique();$t->unsignedBigInteger('order_request_id');$t->unsignedBigInteger('buyer_shop_id');$t->unsignedBigInteger('supplier_shop_id');$t->unsignedInteger('expected_quantity');$t->unsignedInteger('counted_quantity');$t->string('condition',32);$t->string('status',32);$t->text('inspection_note');$t->unsignedBigInteger('inspected_by');$t->timestamps();$t->index(['buyer_shop_id','status']);});
 Schema::create('ra_wholesale_intake_inspection_events',function(Blueprint $t){$t->id();$t->unsignedBigInteger('inspection_id');$t->string('event_type',48);$t->unsignedBigInteger('actor_user_id');$t->text('note');$t->timestamp('created_at');$t->index('inspection_id');});}
 public function down():void {Schema::dropIfExists('ra_wholesale_intake_inspection_events');Schema::dropIfExists('ra_wholesale_intake_inspections');}
};
