<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_customer_record_locks')) {
            Schema::create('ra_customer_record_locks', function (Blueprint $table) {
                $table->foreignId('ra_shop_id')->primary()->constrained('ra_shops')->restrictOnDelete();
            });
        }

        if (!Schema::hasTable('ra_customer_record_events')) {
            Schema::create('ra_customer_record_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
                $table->foreignId('ra_customer_id')->constrained('ra_customers')->restrictOnDelete();
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('actor_name');
                $table->uuid('request_key');
                $table->char('request_hash', 64);
                $table->string('event', 40);
                $table->string('channel', 24)->nullable();
                $table->string('decision', 24)->nullable();
                $table->string('contact_value')->nullable();
                $table->string('evidence_method', 24)->nullable();
                $table->text('purpose_statement')->nullable();
                $table->text('reason')->nullable();
                $table->json('details');
                $table->dateTime('created_at');
                $table->unique(['ra_shop_id', 'request_key'], 'ra_customer_event_request_unique');
                $table->index(['ra_shop_id', 'ra_customer_id', 'id'], 'ra_customer_event_history_idx');
                $table->index(['ra_shop_id', 'ra_customer_id', 'channel', 'id'], 'ra_customer_event_choice_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_customer_record_events');
        Schema::dropIfExists('ra_customer_record_locks');
    }
};
