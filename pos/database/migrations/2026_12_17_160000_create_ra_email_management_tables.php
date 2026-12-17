<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Email Management (17 Dec 2026): shop template copies and defaults, new-address requests, opt-in auto-replies
// with a dry-run log, and staff signatures. Additive only; every feature stays off until RA_EMAIL_MANAGEMENT_ENABLED.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_email_templates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->index();
            $t->string('base_key', 60)->nullable();       // platform template this copy started from
            $t->string('category', 30);
            $t->string('name', 120);
            $t->string('subject', 250);
            $t->longText('body_html');                    // limited markup, sanitised on save
            $t->foreignId('created_by')->nullable();
            $t->foreignId('updated_by')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_email_template_defaults', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id');
            $t->string('target', 80);                     // event:<key> or mailbox:<id>
            $t->string('template_ref', 80);               // platform:<key> or shop:<id>
            $t->foreignId('set_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'target']);
        });
        Schema::create('ra_email_provision_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->index();
            $t->foreignId('requested_by')->nullable();
            $t->string('idempotency_key', 64);
            $t->string('address', 190);
            $t->string('status', 12)->default('requested'); // requested|working|blocked|failed|created
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->string('last_error', 300)->nullable();
            $t->foreignId('mailbox_id')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'idempotency_key']);
            $t->unique(['ra_shop_id', 'address']);
        });
        Schema::create('ra_email_auto_reply_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->index();
            $t->foreignId('mailbox_id')->index();
            $t->string('name', 120);
            $t->string('trigger_type', 10);               // keywords|event
            $t->string('keywords', 500)->nullable();
            $t->string('event_key', 40)->nullable();
            $t->string('template_ref', 80);
            $t->boolean('enabled')->default(false);
            $t->boolean('dry_run')->default(true);
            $t->timestamp('live_since')->nullable();      // only mail received after this gets a real reply
            $t->foreignId('created_by')->nullable();
            $t->foreignId('updated_by')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_email_auto_reply_log', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->index();
            $t->foreignId('rule_id')->index();
            $t->foreignId('mailbox_id');
            $t->string('mode', 8);                        // dry|live
            $t->string('source_ref', 250);                // Message-ID (or event reference)
            $t->string('sender_hash', 64)->index();
            $t->string('sender_masked', 190)->nullable();
            $t->string('status', 12);                     // would_send|sent|skipped|failed|sending
            $t->string('reason', 200)->nullable();
            $t->string('subject', 250)->nullable();
            $t->timestamps();
            $t->unique(['rule_id', 'mode', 'source_ref']);
        });
        Schema::create('ra_email_signatures', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->index();
            $t->foreignId('user_id');
            $t->foreignId('mailbox_id');
            $t->text('body');
            $t->timestamps();
            $t->unique(['user_id', 'mailbox_id']);
        });
    }

    public function down(): void
    {
        foreach (['ra_email_signatures', 'ra_email_auto_reply_log', 'ra_email_auto_reply_rules', 'ra_email_provision_requests', 'ra_email_template_defaults', 'ra_email_templates'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
