<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Additive: marks a shop as a test copy, which can never message a customer or take a card payment. False keeps every shop as it is.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ra_shops', 'test_copy')) Schema::table('ra_shops', fn (Blueprint $t) => $t->boolean('test_copy')->default(false));
    }

    public function down(): void
    {
        if (Schema::hasColumn('ra_shops', 'test_copy')) Schema::table('ra_shops', fn (Blueprint $t) => $t->dropColumn('test_copy'));
    }
};
