<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The shop's own terms and privacy pages, linked from its website checkout and footer. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['terms_url', 'privacy_url'] as $c) {
            if (!Schema::hasColumn('ra_shops', $c)) Schema::table('ra_shops', fn (Blueprint $t) => $t->string($c, 255)->nullable());
        }
    }

    public function down(): void
    {
        foreach (['terms_url', 'privacy_url'] as $c) {
            if (Schema::hasColumn('ra_shops', $c)) Schema::table('ra_shops', fn (Blueprint $t) => $t->dropColumn($c));
        }
    }
};
