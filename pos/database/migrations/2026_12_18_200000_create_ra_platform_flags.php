<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Platform-wide Super Admin settings, starting with "Keep it free". Additive; no rows are written here.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ra_platform_flags')) return;
        Schema::create('ra_platform_flags', function (Blueprint $t) {
            $t->id();
            $t->string('key', 60)->unique();
            $t->string('value', 255);
            $t->foreignId('updated_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_platform_flags');
    }
};
