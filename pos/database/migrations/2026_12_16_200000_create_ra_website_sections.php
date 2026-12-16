<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Trade website batch 1: which storefront sections a shop shows (Repair / Buy / Sell / Accessories / Parts).
// Additive and reversible. A shop with no rows keeps today's behaviour: every section shown.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_website_sections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ra_shop_id')->constrained('ra_shops');
            $t->string('section', 20);                 // repair, buy, sell, accessories, parts
            $t->boolean('enabled')->default(true);
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            // Explicit short name: MySQL rejects auto-generated index names over 64 characters.
            $t->unique(['ra_shop_id', 'section'], 'ra_web_sections_shop_section');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_website_sections');
    }
};
