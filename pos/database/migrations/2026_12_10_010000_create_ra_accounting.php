<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional per-shop accounting export (Xero first, QuickBooks later). Additive. No plan includes the
 * 'accounting-sync' feature (Q-POSACC-6), so nothing can be switched on until the owner decides.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_accounting_connections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->unique()->constrained('ra_shops'); // one provider per shop at a time (Q-POSACC-4)
            $t->string('provider', 20); // xero, quickbooks, simulated (staging only)
            $t->string('status', 20)->default('connected'); // connected, paused, disconnected
            $t->string('organisation_id', 120);
            $t->string('organisation_name', 190);
            $t->timestamp('organisation_confirmed_at')->nullable();
            $t->text('credentials')->nullable(); // encrypted provider tokens; never shown again
            $t->date('sync_from')->nullable(); // nothing before this date is ever sent (no backfill)
            $t->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('disconnected_at')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_accounting_mappings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_accounting_connection_id')->constrained('ra_accounting_connections')->cascadeOnDelete();
            $t->string('local_key', 60); // sales, refunds, vat:2000, payment:cash
            $t->string('remote_code', 60);
            $t->timestamps();
            $t->unique(['ra_accounting_connection_id', 'local_key'], 'ra_acc_map_unique');
        });
        Schema::create('ra_accounting_sync_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_accounting_connection_id')->constrained('ra_accounting_connections');
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('ra_branch_id')->constrained('ra_branches');
            $t->date('business_date');
            $t->string('source_key', 80); // daily:YYYY-MM-DD:branch:ID
            $t->char('payload_hash', 64);
            $t->string('status', 20); // sent, failed, changed
            $t->string('provider_reference', 120)->nullable();
            $t->unsignedInteger('attempts')->default(0);
            $t->text('last_error')->nullable();
            $t->json('totals')->nullable();
            $t->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_accounting_connection_id', 'source_key'], 'ra_acc_sync_unique'); // one posting per day and branch
        });
        Schema::create('ra_accounting_simulated_postings', function (Blueprint $t) {
            $t->id();
            $t->string('organisation_id', 120);
            $t->string('idempotency_key', 191)->unique();
            $t->string('reference', 120);
            $t->json('payload');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_accounting_simulated_postings');
        Schema::dropIfExists('ra_accounting_sync_items');
        Schema::dropIfExists('ra_accounting_mappings');
        Schema::dropIfExists('ra_accounting_connections');
        if (Schema::hasTable('ra_feature_preferences')) \Illuminate\Support\Facades\DB::table('ra_feature_preferences')->where('feature', 'accounting-sync')->delete();
    }
};
