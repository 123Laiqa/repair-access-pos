<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Words of a call with Eva, held only until they are in the shop's own hosting, and how far the typed chats were copied. Additive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_eva_words', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->uuid('call_id');
            $t->unsignedInteger('n'); // place in the call; sent twice, kept once
            $t->string('who', 3); // me or eva
            $t->text('text');
            $t->dateTime('created_at')->index();
            $t->unique(['call_id', 'n']);
        });
        Schema::create('ra_eva_chat_copies', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_shop_id')->primary();
            $t->unsignedBigInteger('typed_upto')->default(0); // last typed message in the folder
            $t->string('problem', 40)->nullable(); // not_connected, not_saved
            $t->dateTime('saved_at')->nullable();
            $t->dateTime('tried_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_eva_chat_copies');
        Schema::dropIfExists('ra_eva_words');
    }
};
