<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How often each part was opened on the shop's own parts website: one number for each part and day, and nothing about who looked. Additive. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_spt_part_views')) return;
        Schema::create('ra_spt_part_views', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops')->cascadeOnDelete();
            $t->date('day');            // UK day
            $t->string('part_id', 24);  // the part's id in SPT
            $t->string('sku', 60);
            $t->string('name', 190);    // as it was on the day, so a part SPT has since removed still has a name
            $t->string('model', 120)->default('');
            $t->string('category', 60)->default('');
            $t->string('brand', 80)->default('');
            $t->unsignedInteger('views')->default(0);
            $t->unique(['ra_shop_id', 'day', 'part_id'], 'ra_spt_part_views_one');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_spt_part_views');
    }
};
