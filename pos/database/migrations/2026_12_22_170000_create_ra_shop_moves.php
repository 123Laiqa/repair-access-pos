<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A shop moving to Repair Access from another POS: the owner's written okay, what it covers, and how far they are. No passwords are ever kept. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_shop_moves')) return;
        Schema::create('ra_shop_moves', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->unsignedBigInteger('user_id');
            $t->string('source_system', 24);
            $t->text('covers');
            $t->string('agreed_name', 120);
            $t->text('agreed_text');
            $t->dateTime('agreed_at');
            $t->string('status', 12)->default('open');
            $t->unsignedBigInteger('session_id')->nullable();
            $t->text('layout_before')->nullable();
            $t->text('missing')->nullable();
            $t->dateTime('ended_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_shop_moves');
    }
};
