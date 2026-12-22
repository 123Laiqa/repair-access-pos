<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Ask AI": each person's private chats with the models on our own server. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ask_ai_chats')) Schema::create('ask_ai_chats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title', 80);
            $t->timestamps();
        });
        if (!Schema::hasTable('ask_ai_messages')) Schema::create('ask_ai_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ask_ai_chat_id')->constrained()->cascadeOnDelete();
            $t->string('role', 10);              // user, assistant
            $t->text('body')->nullable();
            $t->string('status', 10);            // user: sent. assistant: waiting, working, done, failed
            $t->string('model', 80)->nullable();
            $t->uuid('run_id')->nullable();
            $t->dateTime('lease_until')->nullable();
            $t->dateTime('created_at')->nullable();
            $t->dateTime('updated_at')->nullable();
            $t->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ask_ai_messages');
        Schema::dropIfExists('ask_ai_chats');
    }
};
