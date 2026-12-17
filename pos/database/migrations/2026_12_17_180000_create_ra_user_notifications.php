<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Per-person notifications for the bell panel, and which kinds each person counts as important. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_user_notifications')) {
            Schema::create('ra_user_notifications', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $t->unsignedBigInteger('ra_shop_id')->nullable();
                $t->string('kind', 24);
                $t->string('dedupe_key', 64);
                $t->string('title', 160);
                $t->string('body', 500)->nullable();
                $t->string('path', 255)->nullable(); // a path on this site, never a full address
                $t->timestamp('read_at')->nullable();
                $t->timestamps();
                $t->unique(['user_id', 'dedupe_key'], 'ra_user_notif_once');
                $t->index(['user_id', 'read_at']);
            });
        }
        if (!Schema::hasTable('ra_user_notification_prefs')) {
            Schema::create('ra_user_notification_prefs', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $t->string('kind', 24);
                $t->boolean('in_bell');
                $t->timestamps();
                $t->unique(['user_id', 'kind'], 'ra_user_notif_pref_once');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_user_notification_prefs');
        Schema::dropIfExists('ra_user_notifications');
    }
};
