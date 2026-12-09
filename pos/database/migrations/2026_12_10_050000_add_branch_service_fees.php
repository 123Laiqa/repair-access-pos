<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Q19 (decided 2026-12-09, note 0051): flat fees per shop or branch for collection, on-site service and
 * postal return, shown before confirmation. The customer pays postal return by default. Additive and reversible.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_branch_service_charges')) {
            Schema::create('ra_branch_service_charges', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('ra_shop_id')->index();
                $t->unsignedBigInteger('ra_branch_id');
                $t->string('charge_key', 40);
                $t->unsignedInteger('price_pence');
                $t->timestamps();
                $t->unique(['ra_branch_id', 'charge_key'], 'ra_branch_service_charges_unique');
            });
        }
        if (Schema::hasTable('ra_shops') && !Schema::hasColumn('ra_shops', 'postal_return_payer')) {
            Schema::table('ra_shops', fn (Blueprint $t) => $t->string('postal_return_payer', 10)->default('customer'));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_branch_service_charges');
        if (Schema::hasTable('ra_shops') && Schema::hasColumn('ra_shops', 'postal_return_payer')) {
            Schema::table('ra_shops', fn (Blueprint $t) => $t->dropColumn('postal_return_payer'));
        }
    }
};
