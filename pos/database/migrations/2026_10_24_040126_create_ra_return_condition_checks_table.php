<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_return_condition_checks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ra_shop_id');
            $table->unsignedBigInteger('ra_sale_return_line_id')->unique();
            $table->unsignedBigInteger('inspected_by');
            $table->string('condition', 20);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_return_condition_checks');
    }
};
