<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Super Admin mobile app (read-only pilot). Only SHA-256 hashes of tokens are stored. Additive; drop to roll back. */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ra_admin_mobile_tokens')) return;
        Schema::create('ra_admin_mobile_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('kind', 12); // challenge | session
            $t->char('token_hash', 64)->unique();
            $t->char('credential_stamp', 64)->nullable();
            $t->string('device_name', 80)->nullable();
            $t->string('platform', 12)->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->dateTime('expires_at');
            $t->dateTime('last_used_at')->nullable();
            $t->dateTime('revoked_at')->nullable();
            $t->string('revoke_reason', 30)->nullable();
            $t->timestamps();
            $t->index(['user_id', 'kind']);
        });
    }

    public function down(): void { Schema::dropIfExists('ra_admin_mobile_tokens'); }
};
