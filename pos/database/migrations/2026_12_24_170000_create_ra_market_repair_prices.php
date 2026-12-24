<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// What shops around the UK charge for a repair: low, medium and high. One list for every shop, empty until the owner approves loading one.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_market_repair_prices')) return;
        Schema::create('ra_market_repair_prices', function (Blueprint $t) {
            $t->id();
            $t->string('brand_key', 100);
            $t->string('model_key', 150);
            $t->string('repair_key', 80);   // screen, battery, back glass, charging port, camera, or the repair's own name
            $t->unsignedInteger('low_pence')->nullable();
            $t->unsignedInteger('medium_pence')->nullable();
            $t->unsignedInteger('high_pence')->nullable();
            $t->date('checked_on')->nullable();
            $t->timestamps();
            $t->unique(['brand_key', 'model_key', 'repair_key'], 'ra_market_repair_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_market_repair_prices');
    }
};
