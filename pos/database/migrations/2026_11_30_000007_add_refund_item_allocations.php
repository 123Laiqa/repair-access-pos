<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each additive step can resume after interrupted MySQL DDL. Existing
        // column/table shapes are verified by the release schema gate.
        foreach (['allocation_request_sha256', 'allocation_items_sha256'] as $column) {
            if (!Schema::hasColumn('ra_sale_refunds', $column)) {
                Schema::table('ra_sale_refunds', fn (Blueprint $table) => $table->string($column, 64)->nullable());
            }
        }
        if (!Schema::hasTable('ra_refund_line_allocations')) Schema::create('ra_refund_line_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ra_shop_id')->constrained('ra_shops');
            $table->foreignId('ra_branch_id')->constrained('ra_branches');
            $table->foreignId('ra_sale_id')->constrained('ra_sales');
            $table->foreignId('ra_sale_return_id')->constrained('ra_sale_returns');
            $table->foreignId('ra_sale_refund_id')->constrained('ra_sale_refunds');
            $table->foreignId('ra_sale_return_line_id')->constrained('ra_sale_return_lines');
            $table->foreignId('ra_sale_line_id')->constrained('ra_sale_lines');
            $table->unsignedBigInteger('amount_pence');
            $table->unsignedBigInteger('vat_pence')->nullable();
            $table->string('source', 24);
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();
            $table->unique(['ra_sale_refund_id', 'ra_sale_return_line_id'], 'ra_refund_item_unique');
            $table->index(['ra_sale_return_id', 'ra_sale_return_line_id'], 'ra_refund_item_return_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_refund_line_allocations');
        Schema::table('ra_sale_refunds', fn (Blueprint $table) => $table->dropColumn(['allocation_request_sha256', 'allocation_items_sha256']));
    }
};
