<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Logins: one locked store per person. The key that opens it is never here, so nobody on our side can open a password. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_login_vaults', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->unique();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->string('recovery_check', 64);   // sha256 of a value made from the recovery code, never the code
            $t->text('recovery_wrap');          // the store's key, locked with the recovery code
            $t->timestamps();
        });
        Schema::create('ra_login_devices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('vault_id')->index();
            $t->string('name', 80);
            $t->string('host', 190);            // a passkey only works on the address it was made on
            $t->string('credential_hash', 64)->unique();
            $t->text('credential_id');
            $t->text('public_key');
            $t->integer('alg');
            $t->unsignedBigInteger('sign_count')->default(0);
            $t->string('mode', 8);              // prf: key from the passkey; device: key kept by that browser
            $t->string('salt', 64);
            $t->text('wrap');                   // the store's key, locked with this device
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_logins', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('vault_id')->index();
            $t->uuid('uid')->unique();
            $t->text('details');                // name, website, username, email: encrypted at rest, readable by the POS
            $t->text('secret')->nullable();     // the password, locked in the browser
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['ra_logins', 'ra_login_devices', 'ra_login_vaults'] as $t) Schema::dropIfExists($t);
    }
};
