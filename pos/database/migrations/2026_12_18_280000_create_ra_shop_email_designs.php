<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Customer email designs: one row per shop and email when the shop changed it (missing row = defaults),
// plus designs Super Admin switched off platform-wide. Additive; behind RA_EMAIL_DESIGNS.
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_shop_email_settings')) Schema::create('ra_shop_email_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->string('template_key', 40);
            $t->string('design', 10)->default('classic');
            $t->string('color', 7)->nullable();                 // null = shop brand colour
            $t->boolean('enabled')->default(true);
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'template_key']);
        });
        if (!Schema::hasTable('ra_email_design_blocks')) Schema::create('ra_email_design_blocks', function (Blueprint $t) {
            $t->id();
            $t->string('design', 10)->unique();
            $t->unsignedBigInteger('blocked_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_email_design_blocks');
        Schema::dropIfExists('ra_shop_email_settings');
    }
};
