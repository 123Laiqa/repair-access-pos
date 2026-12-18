<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One read-only Google connection per shop for Analytics and Search Console. Tokens encrypted with the app key.
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ra_google_insights_connections')) return;
        Schema::create('ra_google_insights_connections', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->string('provider', 10);
            $t->string('status', 15)->default('active');      // active | disconnected
            $t->text('token_encrypted')->nullable();
            $t->text('refresh_encrypted')->nullable();
            $t->dateTime('token_expires_at')->nullable();
            $t->string('ga_property', 40)->nullable();          // properties/123456789
            $t->string('ga_property_name', 190)->nullable();
            $t->string('sc_site', 255)->nullable();             // sc-domain:example.co.uk or https://www.example.co.uk/
            $t->string('last_error', 255)->nullable();
            $t->unsignedBigInteger('connected_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_google_insights_connections');
    }
};
