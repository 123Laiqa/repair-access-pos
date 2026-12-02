<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void { Schema::create('ra_corporate_billing_decisions',function(Blueprint $t){$t->id();$t->unsignedBigInteger('shop_id')->index();$t->unsignedBigInteger('batch_id')->index();$t->unsignedBigInteger('draft_id')->unique();$t->string('decision',20);$t->text('reason');$t->unsignedBigInteger('actor_id');$t->timestamp('decided_at');$t->timestamps();}); }
 public function down():void {throw new RuntimeException('C15 audit retention: manual audited rollback only');}
};
