<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 0125 customer marketplace app: seller listings, app item choice and app attribution. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_app_sellers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->unique()->constrained('ra_shops');
            $t->string('slug', 60)->unique();
            $t->string('display_name', 120);
            $t->unsignedBigInteger('default_branch_id')->nullable();
            $t->string('status', 16)->default('draft'); // draft | pending | published | paused | rejected
            $t->string('note', 500)->nullable();          // Soft Access note on rejection or pause
            $t->unsignedBigInteger('requested_by')->nullable();
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->dateTime('submitted_at')->nullable();
            $t->dateTime('published_at')->nullable();
            $t->timestamps();
            $t->index('status');
        });
        Schema::create('ra_app_attributions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('seller_id');
            $t->unsignedBigInteger('request_id')->unique();
            $t->string('reference', 32);
            $t->string('kind', 12);
            $t->string('link', 40)->nullable(); // campaign code from the shop's QR/link, if any
            $t->dateTime('created_at');
            $t->index(['ra_shop_id', 'created_at']);
        });
        Schema::table('ra_products', function (Blueprint $t) {
            if (!Schema::hasColumn('ra_products', 'publish_app')) {
                $t->boolean('publish_app')->nullable(); // null: follow publish_website
            }
        });
    }

    public function down(): void
    {
        Schema::table('ra_products', fn (Blueprint $t) => $t->dropColumn('publish_app'));
        Schema::dropIfExists('ra_app_attributions');
        Schema::dropIfExists('ra_app_sellers');
    }
};
