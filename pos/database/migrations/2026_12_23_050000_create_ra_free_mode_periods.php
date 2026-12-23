<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner, 23 Dec 2026: free website licences while Super Admin has free mode on. One row per time it was on. Additive.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ra_free_mode_periods')) Schema::create('ra_free_mode_periods', function (Blueprint $t) {
            $t->id();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('ended_at')->nullable()->index();   // empty: on now
            $t->unsignedBigInteger('started_by')->nullable();
            $t->unsignedBigInteger('ended_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_free_mode_periods');
    }
};
