<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_supplier_catalogue_items')) Schema::create('ra_supplier_catalogue_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_po_supplier_id');
            $t->string('supplier_sku', 100);
            $t->string('name', 180);
            $t->string('compatible', 255)->nullable();
            $t->unsignedBigInteger('cost_pence');
            $t->string('stock_status', 12)->default('unknown'); // in_stock | low | out | unknown
            $t->unsignedBigInteger('ra_product_id')->nullable(); // the shop's own product for this part
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['ra_shop_id', 'ra_po_supplier_id', 'supplier_sku'], 'ra_sup_cat_unique');
            $t->index(['ra_shop_id', 'active'], 'ra_sup_cat_scope_idx');
        });
        if (!Schema::hasTable('ra_supplier_catalogue_imports')) Schema::create('ra_supplier_catalogue_imports', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('ra_po_supplier_id');
            $t->string('source', 12); // csv | feed
            $t->string('sha256', 64);
            $t->unsignedInteger('added')->default(0);
            $t->unsignedInteger('updated')->default(0);
            $t->unsignedInteger('removed')->default(0);
            $t->unsignedBigInteger('applied_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_supplier_catalogue_imports');
        Schema::dropIfExists('ra_supplier_catalogue_items');
    }
};
