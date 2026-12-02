<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_card_terminals')) {
            Schema::create('ra_card_terminals', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ra_shop_id');
                $table->unsignedBigInteger('ra_branch_id')->nullable();
                $table->string('provider', 20);
                $table->string('name', 80);
                $table->text('encrypted_settings');
                $table->string('webhook_token', 64)->unique();
                $table->boolean('active')->default(true);
                $table->timestamp('last_checked_at')->nullable();
                $table->timestamps();
                $table->index(['ra_shop_id', 'active']);
            });
        }
        if (!Schema::hasTable('ra_terminal_payments')) {
            Schema::create('ra_terminal_payments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ra_shop_id');
                $table->unsignedBigInteger('ra_branch_id');
                $table->unsignedBigInteger('ra_card_terminal_id');
                $table->unsignedBigInteger('amount_pence');
                $table->string('reference', 64)->unique();
                $table->string('provider_reference', 128)->nullable();
                $table->string('status', 20)->default('pending');
                $table->string('failure_reason', 255)->nullable();
                $table->text('provider_payload')->nullable();
                $table->unsignedBigInteger('ra_sale_id')->nullable()->unique();
                $table->unsignedBigInteger('created_by');
                $table->timestamps();
                $table->index(['ra_shop_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_terminal_payments');
        Schema::dropIfExists('ra_card_terminals');
    }
};
