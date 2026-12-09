<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 0104 bulk stock: optional per-unit cost on a goods receipt, and the batch it came from.
// Additive and nullable; existing receipts keep using the purchase order line cost.
return new class extends Migration {
    public function up(): void
    {
        Schema::table('ra_goods_receipts', function (Blueprint $t) {
            if (!Schema::hasColumn('ra_goods_receipts', 'unit_cost_pence')) $t->unsignedBigInteger('unit_cost_pence')->nullable();
            if (!Schema::hasColumn('ra_goods_receipts', 'batch_key')) $t->string('batch_key', 36)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('ra_goods_receipts', function (Blueprint $t) {
            if (Schema::hasColumn('ra_goods_receipts', 'batch_key')) { $t->dropIndex(['batch_key']); $t->dropColumn('batch_key'); }
            if (Schema::hasColumn('ra_goods_receipts', 'unit_cost_pence')) $t->dropColumn('unit_cost_pence');
        });
    }
};
