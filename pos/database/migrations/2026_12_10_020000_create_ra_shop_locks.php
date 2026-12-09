<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Owner-only Privacy Lock (Q-LCK-1..2, Q-DSK-2). Additive; dropping the table removes the lock entirely. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_shop_locks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->index();
            // Equals ra_shop_id while the lock is in force and null after restore: one active lock per shop.
            $t->unsignedBigInteger('active_shop_id')->nullable()->unique();
            $t->string('status', 20)->default('locked'); // locked, verified, restored
            $t->boolean('website_offline')->default(false);
            $t->string('reason', 500)->nullable();
            $t->unsignedBigInteger('locked_by');
            $t->timestamp('locked_at');
            $t->unsignedInteger('sessions_ended')->default(0);
            $t->unsignedInteger('grants_revoked')->default(0);
            // Restore step 1 (Soft Access staff): callback to the number on file + owner code.
            $t->unsignedBigInteger('verified_by')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->string('verification_method', 20)->nullable(); // mfa, email_code
            $t->string('callback_note', 250)->nullable();
            $t->string('email_code_hash', 64)->nullable();
            $t->timestamp('email_code_expires_at')->nullable();
            $t->unsignedTinyInteger('email_code_attempts')->default(0);
            // Restore step 2: a second, different Soft Access staff member.
            $t->unsignedBigInteger('restored_by')->nullable();
            $t->timestamp('restored_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_shop_locks');
    }
};
