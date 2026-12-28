<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Places, deliveries that take several goes, and bulk returns for phones by IMEI. New tables and empty columns only. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ra_unit_details', 'placed_at')) Schema::table('ra_unit_details', function (Blueprint $t) {
            $t->timestamp('placed_at')->nullable();
            $t->unsignedBigInteger('technician_id')->nullable();
            $t->string('hold_note', 300)->nullable();
        });
        if (!Schema::hasColumn('ra_phone_batches', 'expected_count')) Schema::table('ra_phone_batches', function (Blueprint $t) {
            $t->unsignedInteger('expected_count')->nullable();
            $t->boolean('finished')->default(true);
        });
        if (!Schema::hasTable('ra_phone_batch_adds')) Schema::create('ra_phone_batch_adds', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_phone_batch_id');
            $t->unsignedInteger('unit_count');
            $t->unsignedBigInteger('cost_pence')->default(0);
            $t->uuid('request_key');
            $t->string('request_hash', 64);
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->unique(['ra_shop_id', 'request_key']);
        });
        if (!Schema::hasTable('ra_phone_returns')) Schema::create('ra_phone_returns', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_branch_id');
            $t->string('kind', 10); // customer or supplier
            $t->unsignedBigInteger('ra_customer_id')->nullable();
            $t->unsignedBigInteger('ra_po_supplier_id')->nullable();
            $t->date('returned_on');
            $t->string('reference', 100)->nullable();
            $t->string('reason', 300)->nullable();
            $t->string('money', 10)->nullable(); // how a customer got their money: cash, card, bank, account
            $t->unsignedInteger('unit_count');
            $t->unsignedBigInteger('pence')->default(0);
            $t->uuid('request_key');
            $t->string('request_hash', 64);
            $t->unsignedBigInteger('created_by');
            $t->timestamps();
            $t->unique(['ra_shop_id', 'request_key']);
            $t->index(['ra_shop_id', 'kind', 'ra_po_supplier_id']);
        });
        if (!Schema::hasTable('ra_phone_return_units')) Schema::create('ra_phone_return_units', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_phone_return_id');
            $t->unsignedBigInteger('ra_serial_unit_id');
            $t->unsignedBigInteger('ra_sale_id')->nullable();
            $t->unsignedBigInteger('ra_sale_return_id')->nullable();
            $t->unsignedBigInteger('pence')->default(0);
            $t->string('place', 12)->nullable();
            $t->index('ra_phone_return_id');
            $t->index('ra_serial_unit_id');
        });
        if (!Schema::hasIndex('ra_unit_events', 'ra_unit_events_shop_kind')) Schema::table('ra_unit_events', fn (Blueprint $t) => $t->index(['ra_shop_id', 'kind', 'id'], 'ra_unit_events_shop_kind'));
    }

    public function down(): void
    {
        foreach (['ra_phone_return_units', 'ra_phone_returns', 'ra_phone_batch_adds'] as $t) Schema::dropIfExists($t);
        Schema::table('ra_unit_events', fn (Blueprint $t) => $t->dropIndex('ra_unit_events_shop_kind'));
        Schema::table('ra_phone_batches', fn (Blueprint $t) => $t->dropColumn(['expected_count', 'finished']));
        Schema::table('ra_unit_details', fn (Blueprint $t) => $t->dropColumn(['placed_at', 'technician_id', 'hold_note']));
    }
};
