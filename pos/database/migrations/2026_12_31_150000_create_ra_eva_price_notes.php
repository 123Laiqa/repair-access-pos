<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Prices Eva noted as far too low or too high in one shop. Only notes: the prices themselves stay where they are. Additive.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_eva_price_notes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('tab', 12);           // repairs, buy, sell, accessories
            $t->char('cell_key', 64);        // the price's place, as ra_price_changes keeps it
            $t->text('cell');
            $t->string('name', 255);
            $t->unsignedInteger('price_pence');
            $t->string('way', 4);            // low, high
            $t->string('why', 255);
            $t->unsignedInteger('off');      // how far out, times 100, for the order
            $t->boolean('by_hand')->default(false);
            $t->dateTime('ok_at')->nullable(); // the shop said this price is right
            $t->unsignedBigInteger('ok_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'tab', 'cell_key'], 'ra_eva_price_note_one');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_eva_price_notes');
    }
};
