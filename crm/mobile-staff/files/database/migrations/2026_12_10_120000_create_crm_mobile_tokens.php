<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Staff mobile app sessions: only a SHA-256 of each token is stored. Additive; drop to roll back. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('crm_mobile_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 12)->default('session'); // challenge | session
            $t->char('token_hash', 64)->unique();
            $t->char('stamp', 64)->nullable();
            $t->string('device_name', 80)->nullable();
            $t->string('platform', 12)->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->dateTime('expires_at');
            $t->dateTime('last_used_at')->nullable();
            $t->dateTime('revoked_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'kind']);
        });
    }

    public function down(): void { Schema::dropIfExists('crm_mobile_tokens'); }
};
