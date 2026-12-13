<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// POS Settings → Appearance. Additive: shop defaults, personal looks and the staff the owner lets change the shop default.
// Rollback drops the three tables; the POS falls back to its built-in colours.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_shop_appearance')) Schema::create('ra_shop_appearance', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->json('colours');
            $t->string('font', 20)->default('default');
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ra_user_appearance')) Schema::create('ra_user_appearance', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->unique();
            $t->unsignedBigInteger('ra_shop_id');
            $t->json('colours');
            $t->string('font', 20)->default('default');
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->index('ra_shop_id');
        });
        if (!Schema::hasTable('ra_appearance_editors')) Schema::create('ra_appearance_editors', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('granted_by')->nullable();
            $t->timestamps();
            $t->unique(['ra_shop_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_appearance_editors');
        Schema::dropIfExists('ra_user_appearance');
        Schema::dropIfExists('ra_shop_appearance');
    }
};
