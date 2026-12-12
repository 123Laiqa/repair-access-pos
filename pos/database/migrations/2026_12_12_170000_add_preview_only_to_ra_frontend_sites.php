<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Additive: a frontend site can be public for browsing while refusing customer writes.
// Default false keeps every existing site exactly as it is.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_frontend_sites') || Schema::hasColumn('ra_frontend_sites', 'preview_only')) return;
        Schema::table('ra_frontend_sites', function (Blueprint $table) {
            $table->boolean('preview_only')->default(false)->after('storefront_enabled');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_frontend_sites', 'preview_only')) {
            Schema::table('ra_frontend_sites', fn (Blueprint $table) => $table->dropColumn('preview_only'));
        }
    }
};
