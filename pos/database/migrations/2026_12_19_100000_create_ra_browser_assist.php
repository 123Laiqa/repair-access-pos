<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Browser assist: consent-based view and control of a customer's Chrome tab (additive; dropping the tables removes it).
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_browser_assist_settings')) {
            Schema::create('ra_browser_assist_settings', function (Blueprint $t) {
                $t->id();
                $t->boolean('shops_enabled')->default(false);
                $t->boolean('ai_enabled')->default(false);
                $t->boolean('internal_browser_on')->default(false);
                $t->string('internal_browser_url', 255)->nullable();
                $t->text('internal_browser_domains')->nullable();
                $t->unsignedInteger('internal_browser_max_minutes')->default(30);
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('ra_browser_assist_sessions')) {
            Schema::create('ra_browser_assist_sessions', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ra_shop_id')->nullable()->index();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->string('controller', 10)->default('staff');
                $t->string('label', 120)->nullable();
                $t->string('status', 12)->default('waiting');
                $t->char('pair_code_hash', 64)->nullable()->index();
                $t->dateTime('pair_expires_at')->nullable();
                $t->char('device_token_hash', 64)->nullable()->unique();
                $t->dateTime('paired_at')->nullable();
                $t->dateTime('view_allowed_at')->nullable();
                $t->dateTime('control_allowed_at')->nullable();
                $t->dateTime('last_seen_at')->nullable();
                $t->dateTime('expires_at')->nullable();
                $t->dateTime('ended_at')->nullable();
                $t->string('ended_by', 20)->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('ra_browser_assist_commands')) {
            Schema::create('ra_browser_assist_commands', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('session_id')->index();
                $t->string('kind', 20);
                $t->text('payload')->nullable();
                $t->string('status', 10)->default('queued');
                $t->mediumText('result')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->boolean('by_ai')->default(false);
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('ra_browser_assist_events')) {
            Schema::create('ra_browser_assist_events', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('session_id')->index();
                $t->string('actor', 20);
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('action', 40);
                $t->dateTime('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['ra_browser_assist_events', 'ra_browser_assist_commands', 'ra_browser_assist_sessions', 'ra_browser_assist_settings'] as $t) Schema::dropIfExists($t);
    }
};
