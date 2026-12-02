<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('ra_loaner_assets',function(Blueprint $t){
   $t->id();$t->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();$t->foreignId('ra_branch_id')->constrained('ra_branches')->restrictOnDelete();$t->foreignId('created_by')->constrained('users')->restrictOnDelete();
   $t->string('asset_tag',100);$t->string('device_description',240);$t->text('starting_condition');$t->string('status',24)->default('available');$t->timestamps();
   $t->unique(['ra_shop_id','asset_tag'],'ra_w105_unique_shop_asset');$t->index(['ra_shop_id','ra_branch_id','status'],'ra_w105_branch_status');
  });
  Schema::create('ra_loaner_asset_events',function(Blueprint $t){
   $t->id();$t->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();$t->foreignId('ra_branch_id')->constrained('ra_branches')->restrictOnDelete();$t->foreignId('ra_loaner_asset_id')->constrained('ra_loaner_assets')->restrictOnDelete();$t->foreignId('performed_by')->constrained('users')->restrictOnDelete();
   $t->string('action',32);$t->longText('snapshot_json');$t->string('reason',500);$t->timestamp('created_at');$t->index(['ra_shop_id','ra_loaner_asset_id','id'],'ra_w105_audit_idx');
  });
 }
 public function down():void {Schema::dropIfExists('ra_loaner_asset_events');Schema::dropIfExists('ra_loaner_assets');}
};
