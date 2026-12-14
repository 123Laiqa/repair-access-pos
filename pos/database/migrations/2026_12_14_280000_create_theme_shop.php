<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Brief 14 Dec (03:48): Theme Shop. Additive: catalogue settings, one design per shop, branding drafts, sandbox sites.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_theme_catalogue')) Schema::create('ra_theme_catalogue', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 60)->unique();
            $t->boolean('listed')->default(true);
            $t->json('filters')->nullable();
            $t->string('pinned_version', 20)->nullable();   // null = newest ready version
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_theme_claims')) Schema::create('ra_theme_claims', function (Blueprint $t) {
            $t->id();
            $t->string('theme_slug', 60)->unique();          // one shop per design: a second claim fails here
            $t->unsignedBigInteger('ra_shop_id')->unique();  // one design per shop
            $t->string('version', 20);
            $t->unsignedBigInteger('claimed_by');
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_theme_branding')) Schema::create('ra_theme_branding', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->string('logo_source', 10)->default('website');  // website, upload, none
            $t->string('logo_path', 120)->nullable();
            $t->string('colour_mode', 10)->default('theme');    // theme, logo, manual
            $t->string('primary', 7)->nullable();
            $t->string('font', 20)->default('theme');
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_theme_sites')) Schema::create('ra_theme_sites', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();     // repeated clicks reuse the same site
            $t->string('theme_slug', 60);
            $t->string('version', 20);
            $t->string('subdomain', 63)->unique();
            $t->string('status', 20)->default('sandbox');       // sandbox: recorded only, no DNS or hosting
            $t->json('branding')->nullable();                   // branding snapshot at activation
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['ra_theme_sites', 'ra_theme_branding', 'ra_theme_claims', 'ra_theme_catalogue'] as $t) Schema::dropIfExists($t);
    }
};
