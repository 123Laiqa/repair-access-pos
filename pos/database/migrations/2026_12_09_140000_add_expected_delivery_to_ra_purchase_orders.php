<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Editable expected arrival date. Nullable: older orders keep "not set".
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ra_purchase_orders', 'expected_delivery_on')) {
            Schema::table('ra_purchase_orders', fn (Blueprint $t) => $t->date('expected_delivery_on')->nullable()->after('notes'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_purchase_orders', 'expected_delivery_on')) {
            Schema::table('ra_purchase_orders', fn (Blueprint $t) => $t->dropColumn('expected_delivery_on'));
        }
    }
};
