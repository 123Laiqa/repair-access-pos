<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Do not rewrite/delete historical diagnostics to satisfy the new index.
        // select() keeps this valid under MySQL's ONLY_FULL_GROUP_BY (Laravel's strict mode), 16 Dec 2026.
        if (DB::table('ra_stripe_payment_attempts')->select('ra_sale_id')->whereNotNull('ra_sale_id')->groupBy('ra_sale_id')
            ->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Existing Stripe attempts contain duplicate sale links. Review them before this migration; no diagnostic data has been deleted.');
        }
        // MySQL DDL commits independently. Resume safely after an interrupted
        // additive migration; the host verifier also checks exact schema shape.
        foreach (['snapshot_sha256' => 'hash', 'provider_create_payload' => 'json',
            'provider_payload_sha256' => 'hash', 'creation_started_at' => 'time', 'checkout_url' => 'text',
            'provider_expires_at' => 'time', 'verified_at' => 'time', 'reconciled_at' => 'time'] as $name => $type) {
            if (!Schema::hasColumn('ra_stripe_payment_attempts', $name)) Schema::table('ra_stripe_payment_attempts', function (Blueprint $table) use ($name, $type) {
                match ($type) {
                    'hash' => $table->char($name, 64)->nullable(), 'json' => $table->json($name)->nullable(),
                    'text' => $table->text($name)->nullable(), default => $table->timestamp($name)->nullable(),
                };
            });
        }
        if (!Schema::hasIndex('ra_stripe_payment_attempts', 'ra_stripe_attempt_sale_unique')) Schema::table('ra_stripe_payment_attempts', function (Blueprint $table) {
            $table->unique('ra_sale_id', 'ra_stripe_attempt_sale_unique');
        });
        if (!Schema::hasTable('ra_stripe_webhook_events')) Schema::create('ra_stripe_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ra_shop_id')->constrained('ra_shops');
            $table->foreignId('ra_stripe_payment_attempt_id')->constrained('ra_stripe_payment_attempts', 'id', 'ra_stripe_event_attempt_fk');
            $table->string('mode', 10);
            $table->string('provider_event_id', 255);
            $table->string('event_type', 100);
            $table->string('provider_object_id', 255);
            $table->char('payload_sha256', 64);
            $table->string('status', 24)->default('received');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['ra_shop_id', 'mode', 'provider_event_id'], 'ra_stripe_event_scope_unique');
            $table->index(['ra_stripe_payment_attempt_id', 'status'], 'ra_stripe_event_attempt_state');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_stripe_webhook_events');
        Schema::table('ra_stripe_payment_attempts', function (Blueprint $table) {
            $table->dropUnique('ra_stripe_attempt_sale_unique');
            $table->dropColumn(['snapshot_sha256', 'provider_create_payload', 'provider_payload_sha256', 'creation_started_at',
                'checkout_url', 'provider_expires_at', 'verified_at', 'reconciled_at']);
        });
    }
};
