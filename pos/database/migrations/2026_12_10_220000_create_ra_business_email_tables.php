<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Business Email: connected shop mailboxes (IMAP/SMTP, secret encrypted), staff assignments, drafts and a send log.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_business_mailboxes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->index();
            $t->string('email', 190);
            $t->string('display_name', 120)->nullable();
            $t->string('imap_host', 190);
            $t->unsignedSmallInteger('imap_port');
            $t->string('imap_encryption', 10);
            $t->string('smtp_host', 190);
            $t->unsignedSmallInteger('smtp_port');
            $t->string('smtp_encryption', 10);
            $t->string('username', 190);
            $t->text('secret')->nullable();               // encrypted with the app key; cleared on disconnect
            $t->string('status', 20)->default('connected'); // connected|disconnected|error
            $t->string('last_error', 300)->nullable();
            $t->timestamp('last_checked_at')->nullable();
            $t->boolean('marketing_sender')->default(false);
            $t->string('sent_folder', 190)->nullable();
            $t->foreignId('created_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'email']);
        });
        Schema::create('ra_business_mailbox_users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('mailbox_id')->index();
            $t->foreignId('user_id')->index();
            $t->boolean('can_send')->default(true);
            $t->foreignId('assigned_by')->nullable();
            $t->timestamps();
            $t->unique(['mailbox_id', 'user_id']);
        });
        Schema::create('ra_business_email_drafts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('mailbox_id')->index();
            $t->foreignId('user_id')->index();
            $t->string('mode', 10)->default('new');       // new|reply|forward
            $t->string('source_folder', 190)->nullable();
            $t->unsignedBigInteger('source_uid')->nullable();
            $t->text('to')->nullable();
            $t->text('cc')->nullable();
            $t->string('subject', 250)->nullable();
            $t->longText('body')->nullable();             // encrypted
            $t->timestamps();
        });
        Schema::create('ra_business_email_sends', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->index();
            $t->foreignId('mailbox_id')->index();
            $t->foreignId('user_id')->nullable();
            $t->string('client_token', 64);
            $t->string('mode', 10);
            $t->unsignedSmallInteger('recipient_count')->default(0);
            $t->string('subject_hash', 64)->nullable();
            $t->string('message_id', 250)->nullable();
            $t->string('status', 12)->default('sending');  // sending|sent|failed
            $t->string('error', 300)->nullable();
            $t->timestamps();
            $t->unique(['mailbox_id', 'client_token']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_business_email_sends');
        Schema::dropIfExists('ra_business_email_drafts');
        Schema::dropIfExists('ra_business_mailbox_users');
        Schema::dropIfExists('ra_business_mailboxes');
    }
};
