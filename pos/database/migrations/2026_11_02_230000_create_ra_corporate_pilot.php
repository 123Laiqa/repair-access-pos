<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('ra_corporate_accounts',function(Blueprint $t){$t->id();$t->unsignedBigInteger('shop_id')->index();$t->string('name',160);$t->string('contact_name',120)->nullable();$t->string('contact_email',190)->nullable();$t->string('contact_phone',45)->nullable();$t->string('status',20)->default('active');$t->timestamps();$t->index(['shop_id','id']);});
  Schema::create('ra_corporate_sites',function(Blueprint $t){$t->id();$t->unsignedBigInteger('account_id')->index();$t->string('name',150);$t->string('address',400)->nullable();$t->timestamps();});
  Schema::create('ra_corporate_contracts',function(Blueprint $t){$t->id();$t->unsignedBigInteger('account_id')->index();$t->string('reference',120)->nullable();$t->unsignedInteger('turnaround_days')->nullable();$t->text('terms_note')->nullable();$t->string('status',20)->default('draft');$t->timestamps();});
  Schema::create('ra_corporate_batches',function(Blueprint $t){$t->id();$t->unsignedBigInteger('shop_id')->index();$t->unsignedBigInteger('account_id')->index();$t->unsignedBigInteger('site_id')->nullable();$t->string('reference',120)->nullable();$t->string('po_reference',120)->nullable();$t->string('status',25)->default('draft');$t->unsignedBigInteger('created_by');$t->timestamps();});
  Schema::create('ra_corporate_devices',function(Blueprint $t){$t->id();$t->unsignedBigInteger('batch_id')->index();$t->string('device_label',170);$t->string('device_reference',120)->nullable();$t->text('issue_description')->nullable();$t->string('status',30)->default('awaiting_approval');$t->unsignedBigInteger('last_updated_by')->nullable();$t->timestamps();});
  Schema::create('ra_corporate_events',function(Blueprint $t){$t->id();$t->unsignedBigInteger('batch_id')->index();$t->unsignedBigInteger('device_id')->nullable()->index();$t->unsignedBigInteger('actor_id');$t->string('kind',35);$t->string('old_status',35)->nullable();$t->string('new_status',35)->nullable();$t->string('note',500)->nullable();$t->timestamp('created_at')->useCurrent();});
 }
 public function down():void { throw new \RuntimeException('Reviewed manual rollback required: corporate records must not be automatically deleted.'); }
};
