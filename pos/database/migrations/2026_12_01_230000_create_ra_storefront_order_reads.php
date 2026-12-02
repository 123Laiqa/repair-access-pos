<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_storefront_order_reads', function (Blueprint $table) {
            $table->unsignedBigInteger('ra_shop_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('request_id');
            $table->timestamp('read_at');
            $table->primary(['ra_shop_id', 'user_id', 'request_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_storefront_order_reads');
    }
};
