<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The channel a customer first came from, kept apart from each later booking or sale.
 * Null means Unknown: older records and anything not verified or chosen by staff stay that way.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ra_customers')) return;
        Schema::table('ra_customers', function (Blueprint $t) {
            if (!Schema::hasColumn('ra_customers', 'first_source')) $t->string('first_source', 20)->nullable();
            if (!Schema::hasColumn('ra_customers', 'first_source_recorded_at')) $t->timestamp('first_source_recorded_at')->nullable();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('ra_customers')) return;
        Schema::table('ra_customers', function (Blueprint $t) {
            if (Schema::hasColumn('ra_customers', 'first_source_recorded_at')) $t->dropColumn('first_source_recorded_at');
            if (Schema::hasColumn('ra_customers', 'first_source')) $t->dropColumn('first_source');
        });
    }
};
