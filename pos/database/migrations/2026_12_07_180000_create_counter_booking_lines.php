<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_repair_booking_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ra_repair_id')->constrained('ra_repairs')->cascadeOnDelete();
            $table->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $table->foreignId('ra_branch_id')->constrained('ra_branches');
            $table->foreignId('ra_repair_service_id')->nullable()->constrained('ra_repair_services')->nullOnDelete();
            $table->unsignedSmallInteger('line_position');
            $table->unsignedBigInteger('device_id')->nullable();
            $table->string('device_brand',100);
            $table->string('device_model',130);
            $table->string('device_identity',80);
            $table->string('repair_name',180);
            $table->unsignedBigInteger('price_pence');
            $table->timestamps();
            $table->unique(['ra_repair_id','line_position'],'ra_booking_line_position_unique');
            $table->unique(['ra_repair_id','ra_repair_service_id'],'ra_booking_line_service_unique');
            $table->index(['ra_shop_id','ra_branch_id','ra_repair_id'],'ra_booking_line_scope_idx');
        });
        Schema::create('ra_counter_walk_in_customers', function (Blueprint $table) {
            $table->foreignId('ra_shop_id')->primary()->constrained('ra_shops')->cascadeOnDelete();
            $table->foreignId('ra_customer_id')->unique()->constrained('ra_customers')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_repair_booking_lines');
        Schema::dropIfExists('ra_counter_walk_in_customers');
    }
};
