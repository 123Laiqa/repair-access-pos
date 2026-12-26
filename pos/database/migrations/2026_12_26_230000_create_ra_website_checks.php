<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Speed checks of a shop's website, and which pages were already told to Bing and others. Additive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_website_speed', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->string('host', 190);
            $t->string('status', 12)->default('asked'); // asked, running, done, failed
            $t->string('problem', 20)->nullable(); // limit, unreachable, no_answer
            $t->unsignedTinyInteger('phone')->nullable();
            $t->unsignedTinyInteger('computer')->nullable();
            $t->text('details')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_website_news', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_shop_id')->primary();
            $t->boolean('on')->default(false);
            $t->string('site_key', 64);
            $t->string('host', 190)->nullable();
            $t->mediumText('pages')->nullable();
            $t->unsignedInteger('told')->default(0);
            $t->string('problem', 20)->nullable();
            $t->dateTime('told_at')->nullable();
            $t->dateTime('tried_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_website_news');
        Schema::dropIfExists('ra_website_speed');
    }
};
