<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_agent_shops')) Schema::create('ra_agent_shops', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_shop_id')->primary();
            $t->boolean('share')->default(true); // false: the owner keeps it all
            $t->timestamps();
        });
        // One person's view, and what the owner gives them. Blank means the owner has not set it.
        if (!Schema::hasTable('ra_agent_people')) Schema::create('ra_agent_people', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id')->primary();
            $t->unsignedBigInteger('ra_shop_id')->index();
            $t->string('view', 8)->nullable(); // ai | classic
            $t->unsignedInteger('messages')->nullable();
            $t->unsignedInteger('ptt')->nullable();
            $t->unsignedInteger('live')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_agent_people_use')) Schema::create('ra_agent_people_use', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('user_id');
            $t->date('day');
            $t->unsignedInteger('messages')->default(0);
            $t->unsignedInteger('voice_seconds')->default(0);
            $t->unsignedInteger('ptt_seconds')->default(0);
            $t->timestamps();
            $t->unique(['user_id', 'day']);
            $t->index(['ra_shop_id', 'day']);
        });
        if (!Schema::hasColumn('ra_support_chat_threads', 'title')) Schema::table('ra_support_chat_threads', fn (Blueprint $t) => $t->string('title', 80)->nullable());
        if (!Schema::hasColumn('ra_support_chat_messages', 'data')) Schema::table('ra_support_chat_messages', fn (Blueprint $t) => $t->longText('data')->nullable());
    }

    public function down(): void
    {
        foreach (['ra_agent_people_use', 'ra_agent_people', 'ra_agent_shops'] as $n) Schema::dropIfExists($n);
        if (Schema::hasColumn('ra_support_chat_threads', 'title')) Schema::table('ra_support_chat_threads', fn (Blueprint $t) => $t->dropColumn('title'));
        if (Schema::hasColumn('ra_support_chat_messages', 'data')) Schema::table('ra_support_chat_messages', fn (Blueprint $t) => $t->dropColumn('data'));
    }
};
