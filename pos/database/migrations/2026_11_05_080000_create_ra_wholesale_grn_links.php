<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  if(!Schema::hasTable('ra_wholesale_grn_links')) Schema::create('ra_wholesale_grn_links',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('inspection_id')->unique();$t->unsignedBigInteger('intake_draft_id');
   $t->unsignedBigInteger('buyer_shop_id');$t->unsignedBigInteger('po_id');$t->unsignedBigInteger('po_line_id')->unique();
   $t->unsignedBigInteger('ra_product_id');$t->unsignedBigInteger('branch_id');$t->unsignedInteger('expected_quantity');
   $t->string('status',32)->default('linked_for_manual_grn');$t->text('link_note');$t->unsignedBigInteger('linked_by');$t->timestamps();
   $t->index(['buyer_shop_id','po_id']);
  });
  if(!Schema::hasTable('ra_wholesale_grn_link_events')) Schema::create('ra_wholesale_grn_link_events',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('link_id');$t->string('action',48);$t->unsignedBigInteger('user_id');$t->text('note');$t->timestamp('created_at');$t->index('link_id');
  });
 }
 public function down():void {Schema::dropIfExists('ra_wholesale_grn_link_events');Schema::dropIfExists('ra_wholesale_grn_links');}
};
