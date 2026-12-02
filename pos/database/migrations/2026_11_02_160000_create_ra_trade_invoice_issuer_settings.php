<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  if (Schema::hasTable('ra_trade_invoice_issuer_settings')) return;
  Schema::create('ra_trade_invoice_issuer_settings', function(Blueprint $t) {
   $t->bigIncrements('id');
   $t->string('scope_key',80)->unique(); // platform or provider:<application_id>
   $t->unsignedBigInteger('provider_application_id')->nullable()->index();
   $t->string('legal_name',200);
   $t->string('trading_name',200)->nullable();
   $t->string('registered_address',1000);
   $t->string('company_number',48)->nullable();
   $t->string('vat_status',24)->default('unknown'); // unknown, registered, not_registered
   $t->string('vat_number',32)->nullable();
   $t->string('invoice_prefix',24); // reserved only, no numbering issued
   $t->string('currency',3)->default('GBP');
   $t->boolean('verified_for_issue')->default(false); // always false in Phase 4A
   $t->unsignedBigInteger('updated_by')->nullable();
   $t->timestamps();
  });
 }
 public function down(): void { throw new \RuntimeException('Manual reviewed rollback required: never auto-drop issuer identity settings.'); }
};
