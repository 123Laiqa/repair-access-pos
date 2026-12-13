<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// SEO A1: per-shop website SEO settings and per-page overrides. Additive; every shop starts switched off.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_seo_settings')) Schema::create('ra_seo_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->unique()->constrained('ra_shops')->cascadeOnDelete();
            $t->boolean('enabled')->default(false);
            $t->string('area', 120)->nullable();
            $t->boolean('include_repairs')->default(true);
            $t->boolean('include_products')->default(true);
            $t->boolean('include_branches')->default(true);
            $t->string('booking_path', 190)->nullable();
            $t->string('repair_title', 190)->nullable();
            $t->string('repair_description', 300)->nullable();
            $t->string('product_title', 190)->nullable();
            $t->string('product_description', 300)->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_seo_overrides')) Schema::create('ra_seo_overrides', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->string('page_key', 120);
            $t->string('title', 190)->nullable();
            $t->string('description', 300)->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'page_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_seo_overrides');
        Schema::dropIfExists('ra_seo_settings');
    }
};
