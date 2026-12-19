<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner, 19 Dec call: each shop chooses whether Device type or Brand comes first in Device types, Brands & Models
// (Model is always last). Empty means Device type first, the order every shop had before. Additive.
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('ra_shops', 'catalogue_level_order')) {
            Schema::table('ra_shops', fn (Blueprint $t) => $t->string('catalogue_level_order', 12)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_shops', 'catalogue_level_order')) {
            Schema::table('ra_shops', fn (Blueprint $t) => $t->dropColumn('catalogue_level_order'));
        }
    }
};
