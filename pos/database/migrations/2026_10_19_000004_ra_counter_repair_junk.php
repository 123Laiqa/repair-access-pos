<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void { Schema::create('ra_counter_repair_junk',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ra_shop_id');$t->unsignedBigInteger('repair_service_id');$t->boolean('was_active');$t->unsignedBigInteger('junked_by');$t->timestamp('junked_at');$t->timestamps();$t->unique(['ra_shop_id','repair_service_id'],'ra_crj_shop_service_unique');$t->index('repair_service_id');}); }
 public function down():void {Schema::dropIfExists('ra_counter_repair_junk');}
};
