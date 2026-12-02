<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_storefront_domains')) {
            return;
        }
        Schema::create('ra_storefront_domains', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ra_shop_id');
            $table->string('domain', 253)->unique();
            $table->string('display_name', 120)->nullable();
            $table->unsignedBigInteger('default_branch_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index('ra_shop_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_storefront_domains');
    }
};
