<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_google_calendar_links', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id')->unique();
            $t->string('calendar_id', 255)->default('primary');
            $t->text('refresh_token_encrypted');
            $t->text('access_token_encrypted')->nullable();
            $t->timestamp('access_expires_at')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamp('last_run_at')->nullable();
            $t->string('last_error', 255)->nullable();
            $t->unsignedBigInteger('connected_by')->nullable();
            $t->timestamps();
            $t->index('ra_shop_id');
        });
        Schema::create('ra_google_calendar_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_google_calendar_link_id');
            $t->unsignedBigInteger('ra_public_repair_request_id');
            $t->string('google_event_id', 255);
            $t->char('synced_hash', 40);
            $t->timestamps();
            $t->unique(['ra_google_calendar_link_id', 'ra_public_repair_request_id'], 'ra_gcal_event_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_google_calendar_events');
        Schema::dropIfExists('ra_google_calendar_links');
    }
};
