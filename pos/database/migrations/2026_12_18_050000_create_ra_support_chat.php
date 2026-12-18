<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Repair Agent support chat: POS users and the Repair Access support team (additive; switch RA_SUPPORT_CHAT_ENABLED). */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_support_chat_threads')) {
            Schema::create('ra_support_chat_threads', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ra_shop_id');
                $t->unsignedBigInteger('user_id');
                $t->string('status', 8)->default('open'); // open | closed
                $t->unsignedBigInteger('assigned_to')->nullable();
                $t->unsignedInteger('support_unread')->default(0);
                $t->unsignedInteger('shop_unread')->default(0);
                $t->dateTime('last_message_at')->nullable();
                $t->dateTime('closed_at')->nullable();
                $t->timestamps();
                $t->index(['ra_shop_id', 'user_id', 'status']);
                $t->index(['status', 'last_message_at']);
            });
        }
        if (!Schema::hasTable('ra_support_chat_messages')) {
            Schema::create('ra_support_chat_messages', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('thread_id');
                $t->string('sender', 8); // shop | support | system
                $t->unsignedBigInteger('user_id')->nullable();
                $t->text('body');
                $t->string('client_token', 64)->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unique(['thread_id', 'client_token'], 'ra_support_chat_msg_once');
                $t->index(['thread_id', 'id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_support_chat_messages');
        Schema::dropIfExists('ra_support_chat_threads');
    }
};
