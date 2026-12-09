<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ra_shops', 'website_public_contact')) {
            Schema::table('ra_shops', fn (Blueprint $table) => $table->json('website_public_contact')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('ra_shops', fn (Blueprint $table) => $table->dropColumn('website_public_contact'));
    }
};
