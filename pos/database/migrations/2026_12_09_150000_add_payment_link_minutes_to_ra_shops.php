<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Shop-chosen payment link lifetime in minutes. NULL keeps the 45-minute default.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ra_shops', 'payment_link_minutes')) {
            Schema::table('ra_shops', fn (Blueprint $t) => $t->unsignedSmallInteger('payment_link_minutes')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_shops', 'payment_link_minutes')) {
            Schema::table('ra_shops', fn (Blueprint $t) => $t->dropColumn('payment_link_minutes'));
        }
    }
};
