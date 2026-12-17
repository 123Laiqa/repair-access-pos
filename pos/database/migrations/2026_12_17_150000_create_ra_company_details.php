<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The business behind Repair Access, as shown on the Terms and Privacy pages (owner's request, 17 Dec 2026:
 * "leave the business company legal details, I'll update them from Super Admin"). One row, filled in from
 * Super Admin → Company & legal details. Additive: nothing reads it until the pages are opened.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_company_details')) {
            return;
        }
        Schema::create('ra_company_details', function (Blueprint $t) {
            $t->id();
            $t->string('legal_name', 190)->nullable();
            $t->string('registered_address', 500)->nullable();
            $t->string('company_number', 20)->nullable();
            $t->string('ico_number', 20)->nullable();
            $t->string('contact_email', 190)->nullable();
            $t->string('contact_phone', 40)->nullable();
            // Host of the static sales website (e.g. example.co.uk), for links from the sign-up pages.
            $t->string('sales_site_host', 190)->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_company_details');
    }
};
