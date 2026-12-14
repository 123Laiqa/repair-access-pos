<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Soft Access company VAT on its own service invoices (platform statements), separate from every shop's VAT settings.
 * Off by default. Charges stay net; each statement keeps the VAT rate and number it was issued with.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_company_vat_settings')) Schema::create('ra_company_vat_settings', function (Blueprint $t) {
            $t->id();
            $t->boolean('vat_enabled')->default(false);
            $t->string('vat_number', 20)->nullable();
            $t->date('effective_from')->nullable();          // HMRC effective date of registration
            $t->unsignedInteger('rate_bps')->default(2000);  // standard rate, 20%
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        Schema::table('ra_platform_statements', function (Blueprint $t) {
            $t->unsignedBigInteger('net_pence')->nullable();
            $t->unsignedBigInteger('vat_pence')->default(0);
            $t->unsignedInteger('vat_rate_bps')->nullable();  // null: issued without VAT
            $t->string('vat_number', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ra_platform_statements', function (Blueprint $t) {
            $t->dropColumn(['net_pence', 'vat_pence', 'vat_rate_bps', 'vat_number']);
        });
        Schema::dropIfExists('ra_company_vat_settings');
    }
};
