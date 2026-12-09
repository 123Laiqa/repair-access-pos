<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Desktop POS devices: enrolment, revocable credential, offline window and outbox (Q-DSK-2/3).
// Additive only; rollback drops the three tables. Nothing else reads them.
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_devices')) Schema::create('ra_devices', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->nullable();
            $t->unsignedBigInteger('ra_branch_id')->nullable();
            $t->string('kind', 16)->default('desktop');
            $t->string('name', 80);
            $t->string('platform', 40)->nullable();
            $t->string('status', 16)->default('pending'); // pending | active | revoked | expired
            $t->string('pairing_code_hash', 64)->nullable()->unique();
            $t->string('enrol_secret_hash', 64)->nullable()->unique();
            $t->timestamp('pairing_expires_at')->nullable();
            $t->string('token_hash', 64)->nullable()->unique();
            $t->boolean('token_issued')->default(false);
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->unsignedBigInteger('revoked_by')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->string('revoke_reason', 200)->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('offline_until')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'status']);
        });
        if (!Schema::hasTable('ra_device_settings')) Schema::create('ra_device_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->unsignedSmallInteger('offline_hours')->default(12);
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_device_outbox')) Schema::create('ra_device_outbox', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_device_id');
            $t->uuid('client_uuid');
            $t->string('kind', 24); // cash_sale | repair_intake
            $t->string('payload_hash', 64);
            $t->text('payload');
            $t->timestamp('created_offline_at');
            $t->string('status', 16); // posted | needs_review | rejected | resolved
            $t->string('message', 500)->nullable();
            $t->unsignedBigInteger('ra_sale_id')->nullable();
            $t->unsignedBigInteger('ra_repair_id')->nullable();
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('review_note', 500)->nullable();
            $t->timestamps();
            $t->unique(['ra_device_id', 'client_uuid']);
            $t->index(['ra_shop_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_device_outbox');
        Schema::dropIfExists('ra_device_settings');
        Schema::dropIfExists('ra_devices');
    }
};
