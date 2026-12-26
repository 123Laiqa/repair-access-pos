<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Repair counter and Work list layouts: the layout a shop had before (one tap back), and a time beside a repair's due date. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ra_shop_layouts', 'before')) Schema::table('ra_shop_layouts', fn (Blueprint $t) => $t->text('before')->nullable());
        // "15:30". Late is still worked out from the date alone.
        if (!Schema::hasColumn('ra_repairs', 'due_time')) Schema::table('ra_repairs', fn (Blueprint $t) => $t->string('due_time', 5)->nullable());
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_shop_layouts', 'before')) Schema::table('ra_shop_layouts', fn (Blueprint $t) => $t->dropColumn('before'));
        if (Schema::hasColumn('ra_repairs', 'due_time')) Schema::table('ra_repairs', fn (Blueprint $t) => $t->dropColumn('due_time'));
    }
};
