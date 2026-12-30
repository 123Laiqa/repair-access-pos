<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Shop-wide screen protector and cover prices for repair bookings. A shop without a row uses config/ra_repair_extras.php.
return new class extends Migration {
    public function up(): void {
        Schema::create('ra_repair_booking_prices', function (Blueprint $table) {
            $table->unsignedBigInteger('ra_shop_id')->primary();
            foreach (['protector', 'cover', 'both'] as $kind) $table->unsignedInteger($kind.'_pence')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('ra_repair_booking_prices'); }
};
