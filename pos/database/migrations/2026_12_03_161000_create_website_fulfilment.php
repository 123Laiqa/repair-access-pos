<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_website_fulfilment', function (Blueprint $t) {
            $t->foreignId('ra_shop_id')->primary()->constrained('ra_shops')->cascadeOnDelete();
            $t->boolean('enabled')->default(false);
            $t->foreignId('dispatch_branch_id')->nullable()->constrained('ra_branches')->nullOnDelete();
            $t->boolean('free_delivery')->default(false);
            $t->foreignId('postage_product_id')->nullable()->constrained('ra_products')->nullOnDelete();
            $t->string('tariff',30)->nullable();
            $t->unsignedSmallInteger('parcel_limit')->default(1);
            $t->json('excluded_areas');
            $t->boolean('all_products')->default(false);
            $t->json('products');
            $t->json('trade_disabled');
            $t->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('ra_website_fulfilment'); }
};
