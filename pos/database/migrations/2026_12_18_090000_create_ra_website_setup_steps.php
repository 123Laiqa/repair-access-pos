<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Website Management as a step-by-step setup (owner, 18 Dec 2026): which steps a shop has finished or skipped. Additive.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_website_setup_steps')) return;
        Schema::create('ra_website_setup_steps', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('step', 40);
            $t->string('status', 10);               // done | skipped
            $t->unsignedBigInteger('updated_by');
            $t->timestamps();
            $t->unique(['ra_shop_id', 'step']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_website_setup_steps');
    }
};
