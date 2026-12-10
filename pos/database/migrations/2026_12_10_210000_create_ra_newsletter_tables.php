<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_newsletter_subscribers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->string('email', 200);
            $t->string('status', 20)->default('subscribed'); // subscribed | unsubscribed
            $t->string('source', 30);
            $t->timestamp('consent_at');
            $t->string('consent_text', 300);
            $t->char('consent_ip_hash', 64)->nullable();
            $t->timestamp('unsubscribed_at')->nullable();
            $t->string('unsubscribed_via', 30)->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'email']);
            $t->index(['ra_shop_id', 'status']);
        });
        Schema::create('ra_newsletter_campaigns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('subject', 150);
            $t->text('body');
            $t->string('status', 20)->default('sending'); // sending | sent | partial
            $t->unsignedInteger('recipients')->default(0);
            $t->unsignedInteger('sent')->default(0);
            $t->unsignedInteger('failed')->default(0);
            $t->timestamps();
        });
        Schema::create('ra_newsletter_deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('campaign_id')->constrained('ra_newsletter_campaigns')->cascadeOnDelete();
            $t->foreignId('subscriber_id')->constrained('ra_newsletter_subscribers')->cascadeOnDelete();
            $t->string('status', 20)->default('pending'); // pending | sent | failed | skipped
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->unique(['campaign_id', 'subscriber_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_newsletter_deliveries');
        Schema::dropIfExists('ra_newsletter_campaigns');
        Schema::dropIfExists('ra_newsletter_subscribers');
    }
};
