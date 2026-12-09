<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Q-SUP-2 phase 1: live support sessions and their log. Screen contents are never stored. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_live_support_sessions')) {
            Schema::create('ra_live_support_sessions', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ra_shop_id')->index();
                $t->unsignedBigInteger('user_id')->index();          // the shop user who shares
                $t->string('code_hash', 64)->index();
                $t->string('status', 16)->default('waiting');          // waiting | live | ended
                $t->unsignedBigInteger('viewer_id')->nullable();       // Soft Access staff member who joined
                $t->timestamp('consented_at');
                $t->timestamp('join_by');
                $t->timestamp('expires_at');
                $t->timestamp('joined_at')->nullable();
                $t->timestamp('last_frame_at')->nullable();
                $t->timestamp('ended_at')->nullable();
                $t->string('end_reason', 32)->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('ra_live_support_events')) {
            Schema::create('ra_live_support_events', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('session_id')->index();
                $t->unsignedBigInteger('ra_shop_id')->index();
                $t->string('kind', 32);
                $t->string('actor_type', 16);                          // shop | staff | system
                $t->unsignedBigInteger('actor_id')->nullable();
                $t->json('details')->nullable();
                $t->timestamp('created_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_live_support_events');
        Schema::dropIfExists('ra_live_support_sessions');
    }
};
