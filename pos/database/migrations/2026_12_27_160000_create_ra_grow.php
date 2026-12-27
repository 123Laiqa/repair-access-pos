<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Only adds tables: domain choices, trade sign-ups, the academy, the shared video store and automatic SEO work. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_domain_choices')) Schema::create('ra_domain_choices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->string('domain', 190);
            $t->boolean('owned')->default(false);
            $t->string('status', 12)->default('asked'); // asked, checked, taken, done
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_trade_join')) Schema::create('ra_trade_join', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_shop_id')->primary();
            $t->boolean('on')->default(false);
            $t->string('url', 255)->nullable();
            $t->string('intro', 300)->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_trade_signups')) Schema::create('ra_trade_signups', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('company', 160);
            $t->string('contact', 100);
            $t->string('email', 190);
            $t->string('phone', 40);
            $t->string('address', 300)->nullable();
            $t->string('company_number', 20)->nullable();
            $t->string('vat_number', 32)->nullable();
            $t->text('needs')->nullable();
            $t->string('status', 12)->default('new'); // new, talking, approved, declined
            $t->string('note', 500)->nullable();
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'status']);
        });
        if (!Schema::hasTable('ra_academy_lessons')) Schema::create('ra_academy_lessons', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->nullable()->index(); // empty: the central training every shop gets
            $t->string('key', 40)->nullable()->unique();
            $t->string('topic', 20);
            $t->string('title', 120);
            $t->text('body');
            $t->boolean('live')->default(true);
            $t->unsignedInteger('sort')->default(0);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_academy_done')) Schema::create('ra_academy_done', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('lesson_id');
            $t->timestamps();
            $t->unique(['user_id', 'lesson_id']);
        });
        if (!Schema::hasTable('ra_video_shares')) Schema::create('ra_video_shares', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->unsignedBigInteger('ra_video_id')->unique();
            $t->string('template', 40);
            $t->string('title', 80);
            $t->string('mime', 40);
            $t->unsignedInteger('uses')->default(0);
            $t->string('status', 12)->default('waiting'); // waiting, live, down
            $t->unsignedBigInteger('agreed_by');
            $t->timestamp('agreed_at')->nullable();
            $t->timestamps();
            $t->index('status');
        });
        if (!Schema::hasTable('ra_video_share_uses')) Schema::create('ra_video_share_uses', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('share_id');
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_video_id');
            $t->timestamps();
            $t->unique(['share_id', 'ra_video_id']);
        });
        if (!Schema::hasTable('ra_seo_work')) Schema::create('ra_seo_work', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_shop_id')->primary();
            $t->string('level', 8); // basic, plus
            $t->timestamp('ran_at')->nullable();
            $t->text('needs')->nullable();
            $t->unsignedBigInteger('set_by')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_seo_work_log')) Schema::create('ra_seo_work_log', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('kind', 12);  // page, post, news, speed
            $t->string('ref', 120)->nullable();
            $t->string('what', 255);
            $t->text('data')->nullable();
            $t->boolean('undone')->default(false);
            $t->timestamps();
            $t->index(['ra_shop_id', 'kind']);
        });
        \App\Services\Grow\Academy::fill();
    }

    public function down(): void
    {
        foreach (['ra_seo_work_log', 'ra_seo_work', 'ra_video_share_uses', 'ra_video_shares', 'ra_academy_done', 'ra_academy_lessons', 'ra_trade_signups', 'ra_trade_join', 'ra_domain_choices'] as $t) Schema::dropIfExists($t);
    }
};
