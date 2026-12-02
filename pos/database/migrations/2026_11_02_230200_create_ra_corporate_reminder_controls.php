<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_corporate_reminder_settings',function(Blueprint $t){$t->id();$t->unsignedBigInteger('shop_id')->unique();$t->unsignedTinyInteger('lead_days')->default(2);$t->boolean('enabled')->default(true);$t->unsignedBigInteger('updated_by')->nullable();$t->timestamps();});
  Schema::create('ra_corporate_reminder_acknowledgements',function(Blueprint $t){$t->id();$t->unsignedBigInteger('shop_id');$t->unsignedBigInteger('followup_id');$t->date('due_on');$t->unsignedBigInteger('acknowledged_by');$t->timestamp('acknowledged_at');$t->timestamps();$t->unique(['shop_id','followup_id','due_on'],'ra_corp_reminder_ack_unique');});
 }
 public function down(): void {throw new \RuntimeException('Manual rollback required: reminder acknowledgement history must be preserved.');}
};
