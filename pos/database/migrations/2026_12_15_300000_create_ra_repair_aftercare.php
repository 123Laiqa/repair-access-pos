<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Competitor gaps batch 3: additive tables only, safe to roll back.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_repair_device_access', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_repair_id')->unique();
            $t->string('kind', 12); // pin | password | pattern | none | refused
            $t->text('secret_encrypted')->nullable();
            $t->unsignedBigInteger('recorded_by'); $t->unsignedInteger('views')->default(0);
            $t->unsignedBigInteger('last_viewed_by')->nullable(); $t->timestamp('last_viewed_at')->nullable();
            $t->timestamp('wiped_at')->nullable(); $t->string('wipe_reason', 30)->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'wiped_at']);
        });
        Schema::create('ra_waiver_templates', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->string('title', 120); $t->text('body');
            $t->unsignedInteger('version')->default(1); $t->boolean('active')->default(true);
            $t->boolean('required')->default(false); $t->unsignedBigInteger('updated_by'); $t->timestamps();
            $t->index(['ra_shop_id', 'active']);
        });
        Schema::create('ra_repair_waivers', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_repair_id'); $t->unsignedBigInteger('ra_customer_id');
            $t->unsignedBigInteger('ra_waiver_template_id'); $t->unsignedInteger('template_version');
            $t->string('title', 120); $t->text('body'); $t->char('body_sha256', 64);
            $t->string('signed_name', 120); $t->timestamp('accepted_at'); $t->unsignedBigInteger('recorded_by');
            $t->char('ip_hash', 64)->nullable(); $t->timestamps();
            $t->unique(['ra_repair_id', 'ra_waiver_template_id', 'template_version'], 'ra_repair_waivers_once');
        });
        Schema::create('ra_review_settings', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id')->unique(); $t->boolean('enabled')->default(false);
            $t->string('channel', 10)->default('email'); // email | sms
            $t->unsignedSmallInteger('delay_hours')->default(2); $t->string('review_url', 255)->nullable();
            $t->timestamp('enabled_at')->nullable(); // only repairs collected after this are asked
            $t->unsignedBigInteger('updated_by')->nullable(); $t->timestamps();
        });
        Schema::create('ra_review_requests', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_repair_id')->unique(); $t->unsignedBigInteger('ra_customer_id');
            $t->string('channel', 10); $t->string('status', 12)->default('queued'); // queued | sending | sent | skipped | failed
            $t->string('skip_reason', 60)->nullable(); $t->timestamp('send_after'); $t->timestamp('sent_at')->nullable();
            $t->unsignedBigInteger('ra_sms_outbox_id')->nullable(); $t->string('last_error', 300)->nullable(); $t->timestamps();
            $t->index(['status', 'send_after']);
        });
        Schema::create('ra_customer_contact_prefs', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('ra_shop_id'); $t->unsignedBigInteger('ra_customer_id')->unique();
            $t->boolean('review_requests')->default(true); $t->string('changed_via', 20)->nullable();
            $t->unsignedBigInteger('updated_by')->nullable(); $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['ra_customer_contact_prefs', 'ra_review_requests', 'ra_review_settings', 'ra_repair_waivers', 'ra_waiver_templates',
            'ra_repair_device_access'] as $table) Schema::dropIfExists($table);
    }
};
