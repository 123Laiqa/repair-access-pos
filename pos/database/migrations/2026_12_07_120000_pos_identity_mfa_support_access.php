<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Admin authenticator MFA, verified extra login addresses, and shop-approved time-limited support access. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->text('mfa_secret')->nullable();            // encrypted
            $t->timestamp('mfa_enabled_at')->nullable();
            $t->json('mfa_recovery_codes')->nullable();     // hashed, single use
            $t->unsignedBigInteger('mfa_last_step')->nullable(); // replay protection
            $t->unsignedBigInteger('ra_support_grant_id')->nullable(); // set only on support identities
        });
        Schema::create('ra_login_emails', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('email', 190)->unique();
            $t->timestamp('verified_at')->nullable();
            $t->string('verify_token_hash', 64)->nullable();
            $t->timestamp('verify_expires_at')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_support_access_grants', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('crm_installation', 60);
            $t->string('crm_case_ref', 40);
            $t->string('request_key', 80)->unique(); // idempotent request creation from the CRM
            $t->unsignedBigInteger('staff_crm_id');
            $t->string('staff_name', 120);
            $t->string('staff_email', 190);
            $t->json('branch_ids');
            $t->string('access_level', 20)->default('support'); // support (manager-equivalent), read
            $t->string('reason', 500);
            $t->unsignedTinyInteger('requested_days')->default(1);
            $t->string('status', 20)->default('pending'); // pending, approved, declined, revoked, expired
            $t->unsignedBigInteger('decided_by')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->unsignedBigInteger('revoked_by')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->unsignedBigInteger('support_user_id')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'status']);
        });
        Schema::create('ra_password_resets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('token_hash', 64)->unique();
            $t->string('sent_to', 190);
            $t->timestamp('expires_at');
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_support_handoff_uses', function (Blueprint $t) {
            $t->string('jti', 80)->primary();
            $t->timestamp('expires_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_support_handoff_uses');
        Schema::dropIfExists('ra_password_resets');
        Schema::dropIfExists('ra_support_access_grants');
        Schema::dropIfExists('ra_login_emails');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['mfa_secret', 'mfa_enabled_at', 'mfa_recovery_codes', 'mfa_last_step', 'ra_support_grant_id']));
    }
};
