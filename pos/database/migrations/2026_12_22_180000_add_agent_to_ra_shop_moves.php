<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The owner's separate okay for a helper to read their old POS, what was read of its screens, and a shop's own version of a layout. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ra_shop_moves', 'agent_agreed_at')) Schema::table('ra_shop_moves', function (Blueprint $t) {
            $t->dateTime('agent_agreed_at')->nullable();
            $t->text('agent_agreed_text')->nullable();
            $t->unsignedBigInteger('ra_branch_id')->nullable();
            $t->longText('screens')->nullable();
        });
        if (!Schema::hasColumn('ra_shop_layouts', 'custom')) Schema::table('ra_shop_layouts', fn (Blueprint $t) => $t->text('custom')->nullable());
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_shop_layouts', 'custom')) Schema::table('ra_shop_layouts', fn (Blueprint $t) => $t->dropColumn('custom'));
        if (Schema::hasColumn('ra_shop_moves', 'agent_agreed_at')) Schema::table('ra_shop_moves', fn (Blueprint $t) => $t->dropColumn(['agent_agreed_at', 'agent_agreed_text', 'ra_branch_id', 'screens']));
    }
};
