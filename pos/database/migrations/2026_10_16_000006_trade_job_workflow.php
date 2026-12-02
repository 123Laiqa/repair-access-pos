<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_trade_jobs', function(Blueprint $t){
   $t->id();$t->foreignId('sender_shop_id')->constrained('ra_shops');$t->foreignId('provider_application_id')->constrained('ra_trade_provider_applications');$t->foreignId('service_id')->constrained('ra_trade_provider_services');
   $t->foreignId('created_by')->constrained('users');$t->foreignId('last_updated_by')->nullable()->constrained('users')->nullOnDelete();
   $t->string('device_type',90);$t->string('repair_name',160);$t->string('pricing_type',12);$t->string('method',30);$t->unsignedInteger('method_charge_pence');$t->unsignedInteger('service_price_pence')->nullable();$t->unsignedInteger('quote_price_pence')->nullable();
   $t->string('status',32)->default('requested');$t->string('customer_reference',120)->nullable();$t->text('device_issue')->nullable();$t->text('notes')->nullable();$t->timestamp('quote_offered_at')->nullable();$t->timestamp('quote_accepted_at')->nullable();$t->timestamp('closed_at')->nullable();$t->timestamps();
   $t->index(['sender_shop_id','status']);$t->index(['provider_application_id','status']);
  });
  Schema::create('ra_trade_job_events',function(Blueprint $t){$t->id();$t->foreignId('job_id')->constrained('ra_trade_jobs')->cascadeOnDelete();$t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();$t->string('kind',36);$t->string('from_status',32)->nullable();$t->string('to_status',32);$t->text('note')->nullable();$t->json('details')->nullable();$t->timestamps();$t->index(['job_id','created_at']);});
  Schema::create('ra_trade_job_notifications',function(Blueprint $t){$t->id();$t->foreignId('job_id')->constrained('ra_trade_jobs')->cascadeOnDelete();$t->foreignId('recipient_shop_id')->nullable()->constrained('ra_shops')->nullOnDelete();$t->unsignedBigInteger('recipient_provider_application_id')->nullable();

$t->foreign('recipient_provider_application_id', 'ra_trade_notify_provider_fk')
    ->references('id')
    ->on('ra_trade_provider_applications')
    ->cascadeOnDelete();$t->string('title',180);$t->text('message');$t->timestamp('read_at')->nullable();$t->timestamp('created_at')->nullable();$t->index(['recipient_shop_id','read_at']);$t->index(['recipient_provider_application_id','read_at'],'ra_trade_notify_provider_read_index');});
  Schema::create('ra_trade_mail_outbox',function(Blueprint $t){$t->id();$t->foreignId('job_id')->constrained('ra_trade_jobs')->cascadeOnDelete();$t->string('recipient_email',190);$t->string('subject',190);$t->text('body');$t->string('status',20)->default('pending');$t->unsignedSmallInteger('attempts')->default(0);$t->text('last_error')->nullable();$t->timestamp('sent_at')->nullable();$t->timestamps();$t->index(['status','created_at']);});
 }
 public function down(): void {Schema::dropIfExists('ra_trade_mail_outbox');Schema::dropIfExists('ra_trade_job_notifications');Schema::dropIfExists('ra_trade_job_events');Schema::dropIfExists('ra_trade_jobs');}
};
