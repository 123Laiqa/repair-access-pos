<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Owner-approved 9 Dec 2026: a Super Admin may let a newly created shop account set up its authenticator up to 7 days later. */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ra_mfa_deferrals')) return;
        Schema::create('ra_mfa_deferrals', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->unsignedBigInteger('granted_by');
            $t->timestamp('starts_at');                 // the account's creation time
            $t->timestamp('expires_at');                // starts_at + 7 days; never moved
            $t->string('reason', 300)->nullable();
            $t->timestamp('ended_at')->nullable();
            $t->string('end_reason', 16)->nullable();   // enrolled | revoked | expired
            $t->unsignedBigInteger('ended_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_mfa_deferrals');
    }
};
