<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('ra_trade_provider_settings',function(Blueprint $t){$t->id();$t->foreignId('application_id')->unique()->constrained('ra_trade_provider_applications')->cascadeOnDelete();$t->unsignedSmallInteger('turnaround_days')->default(3);$t->text('profile_description')->nullable();$t->timestamps();});
  Schema::create('ra_trade_provider_methods',function(Blueprint $t){$t->id();$t->foreignId('application_id')->constrained('ra_trade_provider_applications')->cascadeOnDelete();$t->string('method',30);$t->boolean('enabled')->default(false);$t->unsignedInteger('charge_pence')->default(0);$t->timestamps();$t->unique(['application_id','method']);});
  Schema::create('ra_trade_provider_services',function(Blueprint $t){$t->id();$t->foreignId('application_id')->constrained('ra_trade_provider_applications')->cascadeOnDelete();$t->string('device_type',90);$t->string('repair_name',160);$t->string('pricing_type',12);$t->unsignedInteger('price_pence')->nullable();$t->unsignedSmallInteger('turnaround_days')->nullable();$t->boolean('active')->default(true);$t->timestamps();$t->index(['application_id','active']);});
 }
 public function down():void {Schema::dropIfExists('ra_trade_provider_services');Schema::dropIfExists('ra_trade_provider_methods');Schema::dropIfExists('ra_trade_provider_settings');}
};
