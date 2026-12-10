<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 0815: devices a person chose to trust for two-step sign-in. Only a hash of the device secret is stored.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_mfa_trusted_devices')) return;
        Schema::create('ra_mfa_trusted_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->char('token_hash', 64)->unique();
            $t->string('label', 120)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_mfa_trusted_devices');
    }
};
