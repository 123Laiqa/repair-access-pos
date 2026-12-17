<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Website live chat: per-shop settings, visitor threads, messages, staff presence, AI jobs and an audit log.
// Additive only; dropping these tables removes the feature without touching any other data.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_live_chat_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->unique();
            $t->boolean('enabled')->default(false);
            $t->boolean('ai_replies_enabled')->default(false);
            $t->text('ai_channels')->nullable();      // JSON list: retail, trade
            $t->text('ai_branch_ids')->nullable();    // JSON list of branch ids; null = every branch
            $t->string('welcome_message', 500)->nullable();
            $t->string('offline_message', 500)->nullable();
            $t->foreignId('updated_by')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_live_chat_threads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id');
            $t->foreignId('ra_branch_id');
            $t->string('channel', 10);                 // retail|trade
            $t->string('public_id', 32)->unique();
            $t->string('visitor_key_hash', 64);
            $t->string('visitor_name', 60);
            $t->string('visitor_email', 190)->nullable();
            $t->foreignId('storefront_account_id')->nullable();
            $t->string('status', 10)->default('open'); // open|closed
            $t->string('mode', 10)->default('human');  // human|ai
            $t->string('handoff_reason', 30)->nullable();
            $t->foreignId('assigned_user_id')->nullable();
            $t->unsignedInteger('staff_unread')->default(0);
            $t->unsignedInteger('visitor_unread')->default(0);
            $t->boolean('waiting')->default(true);     // the visitor is waiting for a person
            $t->boolean('ai_disclosed')->default(false);
            $t->string('origin_host', 190)->nullable();
            $t->timestamp('last_message_at')->nullable();
            $t->timestamp('last_visitor_message_at')->nullable();
            $t->timestamp('last_staff_message_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'ra_branch_id', 'status']);
        });
        Schema::create('ra_live_chat_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('thread_id')->index();
            $t->foreignId('ra_shop_id');
            $t->string('sender', 10);                  // visitor|staff|ai|system
            $t->foreignId('user_id')->nullable();
            $t->string('sender_label', 60)->nullable();
            $t->text('body');
            $t->string('client_token', 80)->nullable();
            $t->timestamp('created_at')->nullable();
            $t->unique(['thread_id', 'client_token']);
        });
        Schema::create('ra_live_chat_ai_jobs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('thread_id')->index();
            $t->foreignId('ra_shop_id');
            $t->foreignId('trigger_message_id')->unique();
            $t->string('status', 10)->default('queued'); // queued|claimed|posted|dropped
            $t->string('dropped_reason', 30)->nullable();
            $t->string('reply_key', 80)->nullable();
            $t->foreignId('reply_message_id')->nullable();
            $t->timestamp('claimed_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'claimed_at']);
        });
        Schema::create('ra_live_chat_presence', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique();
            $t->foreignId('ra_shop_id')->index();
            $t->timestamp('seen_at');
        });
        Schema::create('ra_live_chat_audit', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->index();
            $t->foreignId('thread_id')->nullable();
            $t->foreignId('user_id')->nullable();
            $t->string('action', 40);
            $t->text('details')->nullable();           // JSON, never message text or contact details
            $t->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['ra_live_chat_audit', 'ra_live_chat_presence', 'ra_live_chat_ai_jobs', 'ra_live_chat_messages', 'ra_live_chat_threads', 'ra_live_chat_settings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
