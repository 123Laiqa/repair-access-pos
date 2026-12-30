<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Owner, 30 Dec 2026: a shop admin may skip the authenticator setup at three sign-ins. One row for each skip used, web or phone app. */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ra_mfa_skips')) return;
        Schema::create('ra_mfa_skips', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->unsignedTinyInteger('skip_no');   // 1, 2 or 3
            $t->string('sign_in', 64);            // the sign-in it belongs to, hashed
            $t->string('via', 8);                 // web | app
            $t->timestamps();
            // Two requests at once can neither use the same skip twice nor charge one sign-in for two.
            $t->unique(['user_id', 'skip_no']);
            $t->unique(['user_id', 'sign_in']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_mfa_skips');
    }
};
