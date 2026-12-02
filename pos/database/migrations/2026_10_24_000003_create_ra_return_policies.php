<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_return_policies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ra_shop_id')->unique();
            $table->unsignedSmallInteger('return_days')->default(14);
            $table->boolean('receipt_required')->default(true);
            $table->boolean('condition_check_required')->default(true);
            $table->text('policy_notes')->nullable();
            $table->timestamps();

            $table->foreign('ra_shop_id')
                ->references('id')
                ->on('ra_shops')
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_return_policies');
    }
};
