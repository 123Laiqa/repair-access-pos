<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_booking_copy_deliveries')) return;
        Schema::create('ra_booking_copy_deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ra_shop_id');
            $table->unsignedBigInteger('ra_branch_id')->nullable();
            $table->string('source', 32);            // storefront | api
            $table->unsignedBigInteger('source_id');
            $table->string('recipient', 254);
            $table->string('state', 16)->default('sending'); // sending | sent | failed
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['source', 'source_id', 'recipient'], 'ra_booking_copy_once');
            $table->index(['ra_shop_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_booking_copy_deliveries');
    }
};
