<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner, 19 Dec call: the optional Series step in the device catalogue is off for every shop until its owner turns it on.
// Additive; existing series rows and model links are kept either way.
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('ra_shops', 'catalogue_series_enabled')) {
            Schema::table('ra_shops', fn (Blueprint $t) => $t->boolean('catalogue_series_enabled')->default(false));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_shops', 'catalogue_series_enabled')) {
            Schema::table('ra_shops', fn (Blueprint $t) => $t->dropColumn('catalogue_series_enabled'));
        }
    }
};
