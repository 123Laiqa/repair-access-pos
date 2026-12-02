<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ra_purchase_order_dispatches')) return;
        Schema::create('ra_purchase_order_dispatches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ra_shop_id')->constrained('ra_shops')->restrictOnDelete();
            $table->foreignId('ra_branch_id')->constrained('ra_branches')->restrictOnDelete();
            $table->foreignId('ra_purchase_order_id')->constrained('ra_purchase_orders')->restrictOnDelete();
            $table->foreignId('ra_po_supplier_id')->constrained('ra_po_suppliers')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('dispatch_key');
            $table->char('request_hash', 64);
            $table->string('recipient_email');
            $table->json('snapshot');
            $table->char('snapshot_sha256', 64);
            $table->string('status', 24)->default('prepared');
            $table->unsignedBigInteger('reviewed_previous_dispatch_id')->nullable();
            $table->string('transport_message_id', 255)->nullable();
            $table->string('error_code', 80)->nullable();
            $table->dateTime('sending_at')->nullable();
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('unknown_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->unique(['ra_shop_id', 'dispatch_key'], 'ra_po_dispatch_shop_key_unique');
            $table->index(['ra_purchase_order_id', 'status'], 'ra_po_dispatch_order_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_purchase_order_dispatches');
    }
};
