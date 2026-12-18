<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner, 18 Dec 2026: the shop owner can reorder the sidebar buttons and hide ones they don't use.
// Additive; dropping the table puts every shop back on the standard order.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_shop_menu_prefs')) return;
        Schema::create('ra_shop_menu_prefs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->text('menu_order')->nullable();
            $t->text('hidden')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_shop_menu_prefs');
    }
};
