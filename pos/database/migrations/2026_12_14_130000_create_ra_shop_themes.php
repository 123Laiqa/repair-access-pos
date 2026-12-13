<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Website themes: which gallery theme each shop has chosen (draft) and published. Additive; rollback drops the table
// and every shop goes back to the standard storefront design.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_shop_themes')) Schema::create('ra_shop_themes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('ra_shop_id')->unique();
            $t->string('draft_theme', 60)->nullable();
            $t->string('draft_version', 20)->nullable();
            $t->string('published_theme', 60)->nullable();
            $t->string('published_version', 20)->nullable();
            $t->timestamp('published_at')->nullable();
            $t->unsignedBigInteger('published_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_shop_themes');
    }
};
