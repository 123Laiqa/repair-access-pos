<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_sale_returns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('ra_branch_id')->constrained('ra_branches');
            $t->foreignId('ra_sale_id')->constrained('ra_sales');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 30)->default('pending');
            $t->string('reason', 500);
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'ra_branch_id', 'status'], 'ra_returns_scope_status_idx');
            $t->index(['ra_sale_id', 'status'], 'ra_returns_sale_status_idx');
        });
        Schema::create('ra_sale_return_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_sale_return_id')->constrained('ra_sale_returns');
            $t->foreignId('ra_sale_line_id')->constrained('ra_sale_lines');
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('amount_pence');
            $t->unsignedBigInteger('vat_pence');
            $t->boolean('restock')->default(false);
            $t->string('condition', 30)->nullable();
            $t->timestamps();
            $t->unique(['ra_sale_return_id', 'ra_sale_line_id'], 'ra_return_line_unique');
            $t->index('ra_sale_line_id');
        });

        Schema::create('ra_sale_refunds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->foreignId('ra_branch_id')->constrained('ra_branches');
            $t->foreignId('ra_sale_id')->constrained('ra_sales');
            $t->foreignId('ra_sale_return_id')->nullable()->constrained('ra_sale_returns');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedBigInteger('amount_pence');
            $t->string('method', 40);
            $t->string('status', 30)->default('pending');
            $t->string('reference', 120)->nullable();
            $t->text('reason');
            $t->uuid('idempotency_key');
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'idempotency_key'], 'ra_refunds_shop_key_unique');
            $t->index(['ra_sale_id', 'status'], 'ra_refunds_sale_status_idx');
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('ra_sale_refunds');
        Schema::dropIfExists('ra_sale_return_lines');
        Schema::dropIfExists('ra_sale_returns');
    }
};
