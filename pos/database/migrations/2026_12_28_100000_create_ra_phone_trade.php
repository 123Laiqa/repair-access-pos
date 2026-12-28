<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phones by IMEI for bulk traders. New tables only; nothing existing changes. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_phone_batches')) Schema::create('ra_phone_batches', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->unsignedBigInteger('ra_po_supplier_id')->nullable();
            $t->string('reference', 100)->nullable();
            $t->date('received_on');
            $t->string('note', 500)->nullable();
            $t->unsignedInteger('unit_count');
            $t->unsignedBigInteger('cost_pence')->default(0);
            $t->uuid('request_key');
            $t->string('request_hash', 64);
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->unique(['ra_shop_id', 'request_key']);
            $t->index(['ra_shop_id', 'ra_po_supplier_id']);
        });
        if (!Schema::hasTable('ra_unit_details')) Schema::create('ra_unit_details', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_serial_unit_id')->primary();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_phone_batch_id')->nullable();
            $t->unsignedBigInteger('ra_po_supplier_id')->nullable();
            $t->date('received_on')->nullable();
            $t->unsignedBigInteger('purchase_pence')->nullable();
            $t->unsignedBigInteger('sale_pence')->nullable();
            $t->string('tax', 12)->nullable();
            $t->string('extra_info', 300)->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'ra_po_supplier_id']);
            $t->index('ra_phone_batch_id');
        });
        if (!Schema::hasTable('ra_unit_costs')) Schema::create('ra_unit_costs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_serial_unit_id');
            $t->string('what', 120);
            $t->unsignedBigInteger('pence');
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('removed_by')->nullable();
            $t->timestamp('removed_at')->nullable();
            $t->boolean('past')->default(false); // belongs to an earlier time the shop owned this phone
            $t->timestamps();
            $t->index(['ra_serial_unit_id', 'removed_at']);
            $t->index(['ra_shop_id', 'id']);
        });
        if (!Schema::hasTable('ra_unit_events')) Schema::create('ra_unit_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_serial_unit_id');
            $t->string('kind', 24);
            $t->string('was', 300)->nullable();
            $t->string('now', 300)->nullable();
            $t->string('note', 300)->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamp('created_at');
            $t->index(['ra_serial_unit_id', 'id']);
        });
        // One product per make, model, size, grade and colour, so the same words always find the same product.
        if (!Schema::hasTable('ra_phone_products')) Schema::create('ra_phone_products', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_product_id')->primary();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('name_key', 64);
            $t->string('type', 40)->nullable();
            $t->string('make', 80);
            $t->string('model', 120);
            $t->string('capacity', 30)->nullable();
            $t->string('grade', 80)->nullable();
            $t->string('colour', 80)->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'name_key']);
        });
        if (!Schema::hasTable('ra_sale_extras')) Schema::create('ra_sale_extras', function (Blueprint $t) {
            $t->unsignedBigInteger('ra_sale_id')->primary();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('sale_type', 40)->nullable();
            $t->string('note', 1000)->nullable();
            $t->unsignedBigInteger('discount_pence')->default(0);
            $t->unsignedInteger('discount_bps')->nullable();
            $t->unsignedBigInteger('charge_pence')->default(0);
            $t->string('charge_name', 100)->nullable();
            $t->string('customer_vat_number', 30)->nullable();
            $t->unsignedBigInteger('reverse_vat_pence')->default(0);
            $t->json('reverse_serials')->nullable();
            $t->timestamps();
            $t->index(['ra_shop_id', 'sale_type']);
        });
    }

    public function down(): void
    {
        foreach (['ra_sale_extras', 'ra_phone_products', 'ra_unit_events', 'ra_unit_costs', 'ra_unit_details', 'ra_phone_batches'] as $t) Schema::dropIfExists($t);
    }
};
