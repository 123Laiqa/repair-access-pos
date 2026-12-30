<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_testweb_merchant_reviews', function (Blueprint $table) {
            $table->unsignedBigInteger('ra_shop_id')->primary();
            $table->unsignedBigInteger('confirmed_by');
            $table->char('account_hash',64)->unique();
            $table->char('pk_hash',64)->unique();
            $table->text('proof');
            $table->timestamp('confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_testweb_merchant_reviews');
    }
};
