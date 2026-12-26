<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// What Eva learns in one shop, and when it was last copied to that shop's own hosting. Additive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_eva_shop_notes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->string('text', 400);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('ra_eva_shop_folders', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_shop_id')->primary();
            $t->char('hash', 64)->nullable();
            $t->string('problem', 40)->nullable(); // not_connected, not_saved
            $t->dateTime('saved_at')->nullable();
            $t->dateTime('tried_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_eva_shop_folders');
        Schema::dropIfExists('ra_eva_shop_notes');
    }
};
