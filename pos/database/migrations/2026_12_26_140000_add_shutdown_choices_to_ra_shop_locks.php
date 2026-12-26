<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * POS Shutdown (26 Dec 2026): what the website and trade orders do while a shop is shut down, and the
 * passcode that reopens it. Additive. down() never touches ra_shop_locks rows, so an active lock stays in force.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('ra_shop_locks', function (Blueprint $t) {
            $t->string('website_mode', 10)->nullable();  // pause, open, offline; null = a lock made before Shutdown
            $t->string('trade_mode', 10)->nullable();    // receive, pause; null = shop has no trade side
            $t->string('passcode_hash', 64)->nullable()->unique();
            $t->string('restored_how', 20)->nullable();  // login, passcode, support
        });
        Schema::create('ra_shutdown_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->string('website_mode', 10)->default('pause');
            $t->string('trade_mode', 10)->default('receive');
            $t->boolean('skip_choice')->default(false);
            // The shop's own saved passcode. Works once; the shop makes a new one after using it.
            $t->string('passcode_hash', 64)->nullable()->unique();
            $t->timestamp('passcode_made_at')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        // Leaves ra_shop_locks alone on purpose: dropping its columns would strand a shop that is shut down.
        Schema::dropIfExists('ra_shutdown_settings');
    }
};
