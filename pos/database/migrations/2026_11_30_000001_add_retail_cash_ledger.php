<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ra_cash_sessions', function (Blueprint $table) {
            // Existing sessions retain their original timestamp-based calculation.
            $table->unsignedSmallInteger('ledger_version')->default(1);
            $table->json('closing_summary')->nullable();
        });

        Schema::create('ra_cash_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ra_shop_id')->constrained('ra_shops');
            $table->foreignId('ra_branch_id')->constrained('ra_branches');
            $table->foreignId('cash_session_id')->nullable()->constrained('ra_cash_sessions');
            $table->string('type', 20);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->bigInteger('amount_pence');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('idempotency_key')->nullable();
            $table->char('request_hash', 64)->nullable();
            $table->string('reason', 500);
            $table->string('reference', 160)->nullable();
            $table->timestamps();
            $table->unique(['ra_shop_id', 'type', 'source_id'], 'ra_cash_source_unique');
            $table->unique(['ra_shop_id', 'idempotency_key'], 'ra_cash_request_unique');
            $table->index(['ra_shop_id', 'ra_branch_id', 'cash_session_id'], 'ra_cash_session_scope_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_cash_entries');
        Schema::table('ra_cash_sessions', function (Blueprint $table) {
            $table->dropColumn(['ledger_version', 'closing_summary']);
        });
    }
};
