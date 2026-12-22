<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Repair Agent Pro: chats (encrypted), what it may change after a Yes, requests for our team, and use per shop. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_agent_pro_settings')) Schema::create('ra_agent_pro_settings', function (Blueprint $t) {
            $t->string('key', 40)->primary();
            $t->text('value')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_agent_pro_shops')) Schema::create('ra_agent_pro_shops', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_shop_id')->primary();
            $t->string('tier', 20);
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_agent_pro_chats')) Schema::create('ra_agent_pro_chats', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('user_id');
            $t->text('title'); // encrypted
            $t->timestamps();
            $t->index(['ra_shop_id', 'user_id', 'updated_at']);
        });
        if (!Schema::hasTable('ra_agent_pro_messages')) Schema::create('ra_agent_pro_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('chat_id')->constrained('ra_agent_pro_chats')->cascadeOnDelete();
            $t->string('role', 10); // owner | agent
            $t->text('body'); // encrypted
            $t->string('via', 10)->default('text'); // text | voice
            $t->string('source', 30)->nullable(); // pos | anthropic | openai
            $t->unsignedBigInteger('action_id')->nullable();
            $t->string('request_key', 80)->nullable()->unique();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_agent_pro_actions')) Schema::create('ra_agent_pro_actions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('user_id');
            $t->string('kind', 20); // feature | brief
            $t->text('details'); // encrypted
            $t->string('status', 20)->default('waiting'); // waiting | done | declined | undone
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('done_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'status']);
        });
        if (!Schema::hasTable('ra_agent_pro_notes')) Schema::create('ra_agent_pro_notes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('user_id');
            $t->text('body'); // encrypted
            $t->timestamps();
            $t->index(['ra_shop_id', 'user_id']);
        });
        if (!Schema::hasTable('ra_agent_pro_leads')) Schema::create('ra_agent_pro_leads', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('action_id')->unique();
            $t->string('need', 60);
            $t->text('brief');
            $t->string('status', 20)->default('new'); // new | contacted | closed
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_agent_pro_use')) Schema::create('ra_agent_pro_use', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->date('day');
            $t->unsignedInteger('messages')->default(0);
            $t->unsignedInteger('voice_seconds')->default(0);
            $t->unsignedInteger('ai_calls')->default(0);
            $t->unsignedBigInteger('cost_micropence')->default(0);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'day']);
        });
    }

    public function down(): void
    {
        foreach (['use', 'leads', 'notes', 'actions', 'messages', 'chats', 'shops', 'settings'] as $n) Schema::dropIfExists('ra_agent_pro_'.$n);
    }
};
