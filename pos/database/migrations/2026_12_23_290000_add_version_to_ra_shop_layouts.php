<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Second edition of the POS layouts. A shop already on a layout keeps the first edition (1) until its owner picks the new one (2). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('ra_shop_layouts', 'edition')) return;
        Schema::table('ra_shop_layouts', fn (Blueprint $t) => $t->unsignedTinyInteger('edition')->default(1));
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_shop_layouts', 'edition')) Schema::table('ra_shop_layouts', fn (Blueprint $t) => $t->dropColumn('edition'));
    }
};
