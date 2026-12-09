<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 0110 staff mobile sign-in. Additive; rollback drops both tables.
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_mobile_challenges')) Schema::create('ra_mobile_challenges', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('token_hash', 64)->unique();
            $t->string('device_name', 80);
            $t->string('platform', 16);
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('expires_at');
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_mobile_sessions')) Schema::create('ra_mobile_sessions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('active_branch_id')->nullable();
            $t->string('device_name', 80);
            $t->string('platform', 16);
            $t->string('token_hash', 64)->unique();
            $t->string('credential_stamp', 64);
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at');
            $t->timestamp('revoked_at')->nullable();
            $t->unsignedBigInteger('revoked_by')->nullable();
            $t->string('revoke_reason', 120)->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'revoked_at']);
            $t->index(['user_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_mobile_sessions');
        Schema::dropIfExists('ra_mobile_challenges');
    }
};
