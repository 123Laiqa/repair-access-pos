<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('ra_corporate_closeouts',function(Blueprint $t){$t->id();$t->unsignedBigInteger('shop_id')->index();$t->unsignedBigInteger('batch_id')->unique();$t->unsignedBigInteger('closed_by');$t->string('handover_reference',120);$t->text('internal_note')->nullable();$t->timestamp('closed_at');$t->timestamps();});
  Schema::create('ra_corporate_billing_drafts',function(Blueprint $t){$t->id();$t->unsignedBigInteger('shop_id')->index();$t->unsignedBigInteger('batch_id')->unique();$t->string('currency',3)->default('GBP');$t->string('reference',120)->nullable();$t->text('description');$t->decimal('amount_ex_vat',12,2);$t->decimal('vat_rate',5,2)->default(20);$t->string('status',20)->default('draft');$t->unsignedBigInteger('created_by');$t->timestamps();});
 }
 public function down():void {throw new RuntimeException('C14 data retention: manual audited rollback only');}
};
