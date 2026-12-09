<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_storefront_page_copy', function (Blueprint $table) {
            $table->foreignId('ra_shop_id')->primary()->constrained('ra_shops')->restrictOnDelete();
            $table->string('brand_name', 100)->nullable();
            $table->string('headline', 140)->nullable();
            $table->text('intro')->nullable();
            $table->unsignedInteger('revision');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('ra_storefront_page_copy')->exists()) {
            throw new RuntimeException('Export saved shop website text before removing this table.');
        }
        Schema::dropIfExists('ra_storefront_page_copy');
    }
};
