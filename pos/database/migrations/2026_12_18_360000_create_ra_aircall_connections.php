<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Aircall caller look-up (RA_AIRCALL), each shop's own Aircall account.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_aircall_connections')) Schema::create('ra_aircall_connections', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->string('api_id', 80);
            $t->text('api_token_encrypted');
            $t->string('hook_hash', 64)->unique();
            $t->text('hook_token_encrypted');
            $t->string('aircall_webhook_token_hash', 64)->nullable();
            $t->boolean('active')->default(false);
            $t->unsignedInteger('cards_sent')->default(0);
            $t->timestamp('last_call_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_aircall_connections');
    }
};
