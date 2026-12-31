<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// When a social link was confirmed: loaded from a checked list, or saved by the shop itself. Older links have none and are not shown on the website.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ra_shop_social_links', 'checked_at')) Schema::table('ra_shop_social_links', fn (Blueprint $t) => $t->timestamp('checked_at')->nullable());
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_shop_social_links', 'checked_at')) Schema::table('ra_shop_social_links', fn (Blueprint $t) => $t->dropColumn('checked_at'));
    }
};
