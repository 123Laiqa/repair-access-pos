<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Manual town-name charges for collection / at-your-address bookings. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_town_tariffs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('booking_type', 24);
            $t->string('town', 80);
            $t->string('town_key', 80);
            $t->unsignedInteger('price_pence');
            $t->timestamps();
            $t->unique(['ra_shop_id', 'booking_type', 'town_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_town_tariffs');
    }
};
