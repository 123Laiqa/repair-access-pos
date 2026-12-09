<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('ra_repair_booking_offers', function(Blueprint $table) {
            $table->unsignedBigInteger('ra_shop_id');
            $table->unsignedBigInteger('device_id');
            $table->primary(['ra_shop_id','device_id']);
            foreach (['protector','cover'] as $kind) {
                $table->unsignedInteger($kind.'_pence')->nullable();
                $table->boolean($kind.'_enabled')->default(false);
            }
        });
    }
    public function down(): void { Schema::dropIfExists('ra_repair_booking_offers'); }
};
