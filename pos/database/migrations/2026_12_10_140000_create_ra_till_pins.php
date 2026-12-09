<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Q-DSK-4: each member of staff sets their own offline till PIN while online.
// Only a slow salted verifier (PBKDF2-SHA256) is stored, never the PIN. Additive; rollback drops the table.
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_till_pins')) Schema::create('ra_till_pins', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('user_id')->unique();
            $t->string('salt', 32);
            $t->unsignedInteger('iterations');
            $t->string('verifier', 64);
            $t->unsignedInteger('version')->default(1);
            $t->dateTime('set_at');
            $t->timestamps();
            $t->index('ra_shop_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_till_pins');
    }
};
