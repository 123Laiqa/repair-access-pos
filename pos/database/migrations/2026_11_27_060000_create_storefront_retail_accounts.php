<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_storefront_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ra_shop_id')->constrained('ra_shops');
            $table->string('email', 200);
            $table->timestamp('verified_at');
            $table->unique(['ra_shop_id', 'email']);
        });
        Schema::create('ra_storefront_account_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ra_shop_id')->constrained('ra_shops');
            $table->string('reference', 32);
            $table->unique(['ra_shop_id', 'reference']);
            $table->foreignId('storefront_account_id')->constrained('ra_storefront_accounts');
        });
    }

    public function down(): void
    {
        Schema::drop('ra_storefront_account_claims');
        Schema::drop('ra_storefront_accounts');
    }
};
